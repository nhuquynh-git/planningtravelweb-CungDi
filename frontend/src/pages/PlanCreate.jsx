import { useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { Modal } from '../components';
import CityPicker from '../components/CityPicker';
import { useAuth } from '../contexts/AuthContext';
import { planService } from '../services/planService';
import { cityLabel, cityService } from '../services/cityService';
import { PLAN_TIERS, PLAN_TYPES, VISIBILITIES } from '../constants/enums';
import { PLAN_TIER_LABELS, PLAN_TYPE_LABELS, VISIBILITY_LABELS } from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import {
  EMPTY_PLAN_FORM,
  clearPlanCreateDraft,
  extractPlanFieldErrors,
  isNoCreditsError,
  loadPlanCreateDraft,
  savePlanCreateDraft,
  validatePlanCreateForm,
} from '../utils/planCreateDraft';

const TIER_HINTS = {
  standard: { desc: 'Miễn phí, chi phí dự tính.', ai: 'Không hỗ trợ AI.' },
  premium: { desc: 'Quãng đường, chi phí thực tế cho cả nhóm.', ai: 'Trợ lý AI: 40 tin/plan, tối đa 15 tin/ngày.' },
};

const generateIdempotencyKey = () => {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `plan_${Date.now()}_${Math.random().toString(36).slice(2, 12)}`;
};

export default function PlanCreate() {
  const navigate = useNavigate();
  const location = useLocation();
  const { user, fetchCurrentUser } = useAuth();

  // Khôi phục nháp ngay ở khởi tạo state (tránh gọi setState trong useEffect và an toàn với StrictMode).
  const [initialDraft] = useState(() => loadPlanCreateDraft(user?.id));
  const [form, setForm] = useState(() => initialDraft?.form ?? EMPTY_PLAN_FORM);
  const [selectedCities, setSelectedCities] = useState([]);
  const [photoReminder, setPhotoReminder] = useState(() => Boolean(initialDraft?.hadPhoto));
  const [notice, setNotice] = useState(() => {
    const purchased = location.state?.creditPurchased;
    if (purchased && typeof purchased.credits === 'number') {
      return `Đã mua thành công ${purchased.credits} lượt Premium (hiện còn ${purchased.balance} lượt). Thông tin plan đã được giữ nguyên, bạn có thể tiếp tục tạo plan.`;
    }
    if (initialDraft) {
      return 'Đã khôi phục thông tin plan bạn đã nhập trước đó.';
    }
    return '';
  });
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [photo, setPhoto] = useState(null);
  const [preview, setPreview] = useState('');
  const [noCreditsModalOpen, setNoCreditsModalOpen] = useState(false);
  const idempotencyKeyRef = useRef(initialDraft?.idempotencyKey || generateIdempotencyKey());
  const submittingRef = useRef(false);

  // Luôn làm mới thông tin user khi mở màn tạo plan để có số lượt Premium mới nhất (QP-01 bước 2).
  const credits = user?.stats?.premium_credits;
  useEffect(() => {
    fetchCurrentUser();
  }, [fetchCurrentUser]);

  useEffect(() => {
    const cityIds = form.destination_city_ids?.length
      ? form.destination_city_ids
      : (form.destination_city_id ? [form.destination_city_id] : []);
    if (cityIds.length === 0) return;
    let active = true;
    Promise.all(cityIds.map((id) => cityService.get(id)))
      .then((cities) => { if (active) setSelectedCities(cities); })
      .catch((err) => { if (active) setError(err.message); });
    return () => { active = false; };
  }, [form.destination_city_id, form.destination_city_ids]);

  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const isOutOfCredits = credits !== undefined && credits < 1;

  const set = (key, value) => {
    idempotencyKeyRef.current = generateIdempotencyKey();
    setForm((prev) => ({ ...prev, [key]: value }));
    setFieldErrors((prev) => {
      if (!prev[key] && !(key === 'start_date' && prev.end_date)) return prev;
      const next = { ...prev };
      delete next[key];
      if (key === 'start_date') delete next.end_date;
      return next;
    });
    if (error) setError('');
  };

  const selectCity = (city) => {
    if (!city || selectedCities.some((selected) => String(selected.id) === String(city.id))) return;
    if (selectedCities.length >= 20) {
      setError('Mỗi plan chọn tối đa 20 điểm đến.');
      return;
    }
    const nextCities = [...selectedCities, city];
    idempotencyKeyRef.current = generateIdempotencyKey();
    setSelectedCities(nextCities);
    setForm((previous) => ({
      ...previous,
      destination: selectedCities.length === 0 ? cityLabel(city) : previous.destination,
      destination_city_id: String(nextCities[0].id),
      destination_city_ids: nextCities.map((destinationCity) => String(destinationCity.id)),
    }));
    setFieldErrors((previous) => {
      if (!previous.destination) return previous;
      const next = { ...previous };
      delete next.destination;
      return next;
    });
    setError('');
  };

  const removeCity = (cityId) => {
    const nextCities = selectedCities.filter((city) => String(city.id) !== String(cityId));
    idempotencyKeyRef.current = generateIdempotencyKey();
    setSelectedCities(nextCities);
    setForm((previous) => ({
      ...previous,
      destination: nextCities.length > 0 ? cityLabel(nextCities[0]) : '',
      destination_city_id: nextCities.length > 0 ? String(nextCities[0].id) : '',
      destination_city_ids: nextCities.map((city) => String(city.id)),
    }));
    setError('');
  };

  const choosePhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      if (preview) URL.revokeObjectURL(preview);
      setPhoto(file);
      setPreview(file ? URL.createObjectURL(file) : '');
      if (file) setPhotoReminder(false);
      setError('');
    } catch (err) {
      event.target.value = '';
      setError(err.message);
    }
  };

  const goToBuyCredits = () => {
    savePlanCreateDraft(user?.id, form, {
      hadPhoto: Boolean(photo || photoReminder),
      idempotencyKey: idempotencyKeyRef.current,
    });
    setNoCreditsModalOpen(false);
    navigate('/premium?returnTo=%2Fplans%2Fnew');
  };

  const executeCreate = async (targetTier) => {
    if (submittingRef.current || busy) return;

    const payloadForm = { ...form, plan_tier: targetTier };
    const nextFieldErrors = validatePlanCreateForm(payloadForm);
    if (Object.keys(nextFieldErrors).length > 0) {
      setFieldErrors(nextFieldErrors);
      setError('Vui lòng kiểm tra lại các trường bắt buộc bên dưới.');
      return;
    }

    submittingRef.current = true;
    setBusy(true);
    setError('');
    setNotice('');
    setFieldErrors({});
    try {
      const plan = await planService.create({
        ...payloadForm,
        start_date: payloadForm.start_date || null,
        end_date: payloadForm.end_date || null,
        idempotency_key: idempotencyKeyRef.current,
      });
      if (photo) {
        try {
          await planService.uploadPhoto(plan.id, photo);
        } catch (uploadErr) {
          console.warn('Plan đã tạo nhưng upload ảnh thất bại:', uploadErr.message);
        }
      }
      clearPlanCreateDraft();
      if (targetTier === 'premium') {
        await fetchCurrentUser();
      }
      navigate(`/plans/${plan.id}`);
    } catch (err) {
      if (targetTier === 'premium' && (isNoCreditsError(err) || err.status === 409)) {
        fetchCurrentUser();
        setError('');
        setNoCreditsModalOpen(true);
        return;
      }
      const apiFieldErrors = extractPlanFieldErrors(err);
      if (Object.keys(apiFieldErrors).length > 0) {
        setFieldErrors(apiFieldErrors);
      }
      setError(err.message || 'Không thể tạo plan. Vui lòng thử lại.');
    } finally {
      submittingRef.current = false;
      setBusy(false);
    }
  };

  const handleCreateAsStandard = async () => {
    setNoCreditsModalOpen(false);
    const nextForm = { ...form, plan_tier: 'standard' };
    if (form.plan_tier !== 'standard') {
      idempotencyKeyRef.current = generateIdempotencyKey();
      setForm(nextForm);
    }
    const nextFieldErrors = validatePlanCreateForm(nextForm);
    if (Object.keys(nextFieldErrors).length > 0) {
      setNotice('');
      setFieldErrors(nextFieldErrors);
      setError('Đã chuyển sang plan Standard. Vui lòng bổ sung thông tin bắt buộc bên dưới.');
      return;
    }
    await executeCreate('standard');
  };

  const submit = async (event) => {
    event.preventDefault();
    if (submittingRef.current || busy) return;

    // Chọn Premium nhưng đã biết hết lượt -> không gửi request, giữ nguyên dữ liệu và mở lựa chọn Mua lượt / Tạo plan Standard.
    if (form.plan_tier === 'premium' && isOutOfCredits) {
      setError('');
      setNoCreditsModalOpen(true);
      return;
    }

    await executeCreate(form.plan_tier);
  };

  const handleCancel = () => {
    clearPlanCreateDraft();
    if (location.state?.fromPremium || location.state?.creditPurchased) {
      navigate('/my-plans', { replace: true });
      return;
    }
    navigate(-1);
  };

  return (
    <div className="page-shell create-layout">
      <form className="create-form" onSubmit={submit} noValidate>
        <h2>Tạo plan mới</h2>
        <p className="page-hint">Nhập thông tin cơ bản. Bạn sẽ thêm route và địa điểm ở bước tiếp theo.</p>
        {notice && <div className="inline-success" role="status">{notice}</div>}
        {error && <div className="inline-error" role="alert">{error}</div>}

        <label className="field">
          <span>Tên plan *</span>
          <input
            className={fieldErrors.title ? 'is-invalid' : ''}
            aria-invalid={Boolean(fieldErrors.title)}
            value={form.title}
            onChange={(e) => set('title', e.target.value)}
            placeholder="Ví dụ: 3 ngày 2 đêm Phú Quốc"
          />
          {fieldErrors.title && <small className="field-error" role="alert">{fieldErrors.title}</small>}
        </label>

        <div className="field">
            <span>Điểm đến *</span>
            <div className="selected-destination-list" aria-label="Điểm đến đã chọn">
              {selectedCities.map((city, index) => (
                <span className="selected-destination-chip" key={city.id}>
                  {index === 0 && <strong>Chính:</strong>}
                  {cityLabel(city)}
                  <button type="button" aria-label={`Xóa ${cityLabel(city)}`} onClick={() => removeCity(city.id)}>×</button>
                </span>
              ))}
            </div>
          <CityPicker
              key={selectedCities.length}
              selectedCity={null}
              defaultValue=""
            onSelect={selectCity}
            error={fieldErrors.destination}
              required={selectedCities.length === 0}
          />
            <small className="city-picker-hint">Chọn tối đa 20 thành phố hoặc vùng; điểm đầu tiên được chọn là điểm đến chính.</small>
        </div>

        <fieldset className="chip-field">
          <legend>Loại hình du lịch *</legend>
          <div className="chip-row">
            {PLAN_TYPES.map((type) => (
              <button key={type} type="button" className={`chip ${form.type === type ? 'is-active' : ''}`} onClick={() => set('type', type)}>
                {PLAN_TYPE_LABELS[type]}
              </button>
            ))}
          </div>
        </fieldset>

        <div className="two-cols">
          <label className="field">
            <span>Ngày bắt đầu</span>
            <input
              type="date"
              className={fieldErrors.start_date ? 'is-invalid' : ''}
              aria-invalid={Boolean(fieldErrors.start_date)}
              value={form.start_date}
              onChange={(e) => set('start_date', e.target.value)}
            />
            {fieldErrors.start_date && <small className="field-error" role="alert">{fieldErrors.start_date}</small>}
          </label>
          <label className="field">
            <span>Ngày kết thúc</span>
            <input
              type="date"
              className={fieldErrors.end_date ? 'is-invalid' : ''}
              aria-invalid={Boolean(fieldErrors.end_date)}
              value={form.end_date}
              onChange={(e) => set('end_date', e.target.value)}
            />
            {fieldErrors.end_date && <small className="field-error" role="alert">{fieldErrors.end_date}</small>}
          </label>
        </div>

        <label className="field">
          <span>Mô tả</span>
          <textarea rows="4" value={form.description} onChange={(e) => set('description', e.target.value)} placeholder="Giới thiệu ngắn về chuyến đi..." />
        </label>

        <label className="field">
          <span>Ảnh bìa từ máy (jpg/png/webp, tối đa 5MB)</span>
          <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
          {photoReminder && (
            <small className="field-reminder">
              Nếu trước đó bạn đã chọn ảnh bìa trước khi đi mua lượt, vui lòng chọn lại ảnh bìa.
            </small>
          )}
        </label>
        {preview && <img className="photo-preview" src={preview} alt="Xem trước ảnh bìa" />}

        <fieldset className="choice-field">
          <legend>Chế độ hiển thị *</legend>
          <div className="choice-row">
            {VISIBILITIES.map((value) => (
              <label key={value} className={`choice ${form.visibility === value ? 'is-active' : ''}`}>
                <input type="radio" name="visibility" checked={form.visibility === value} onChange={() => set('visibility', value)} />
                <span className="choice-icon">{value === 'public' ? <Icon name="globe" /> : <Icon name="lock" />}</span>
                <span><strong>{VISIBILITY_LABELS[value]}</strong><small>{value === 'public' ? 'Mọi người có thể xem, thích, lưu, bình luận.' : 'Chỉ bạn và thành viên được mời xem.'}</small></span>
              </label>
            ))}
          </div>
        </fieldset>

        <fieldset className="choice-field">
          <div className="choice-field-head">
            <legend>Loại plan *</legend>
            <span className={`tier-balance-pill ${isOutOfCredits ? 'is-zero' : ''}`}>
              <Icon name="premium" size={14} />
              Số lượt Premium còn lại: <strong>{credits ?? '…'}</strong>
            </span>
          </div>
          <div className="choice-row">
            {PLAN_TIERS.map((tier) => (
              <label key={tier} className={`choice ${form.plan_tier === tier ? 'is-active' : ''}`}>
                <input type="radio" name="plan_tier" checked={form.plan_tier === tier} onChange={() => set('plan_tier', tier)} />
                <span className="choice-icon">{tier === 'premium' ? <Icon name="premium" /> : <Icon name="wallet" />}</span>
                <span>
                  <strong>{PLAN_TIER_LABELS[tier]}{tier === 'premium' ? ' · tốn 1 lượt' : ' · miễn phí'}</strong>
                  <small>{TIER_HINTS[tier].desc}</small>
                  <small className="tier-ai-note">{TIER_HINTS[tier].ai}</small>
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        {form.plan_tier === 'premium' ? (
          isOutOfCredits ? (
            <div className="tier-note is-empty" role="alert">
              <Icon name="premium" size={18} />
              <div className="tier-empty-content">
                <strong>Bạn đã hết lượt tạo plan Premium</strong>
                <p>
                  Cần 1 lượt để tạo plan Premium. Dữ liệu bạn đã nhập sẽ được giữ nguyên nếu bạn đi mua lượt rồi quay lại,
                  hoặc chuyển sang tạo plan Standard miễn phí.
                </p>
                <div className="tier-empty-actions">
                  <button type="button" className="btn btn-primary btn-sm" onClick={goToBuyCredits}>
                    Mua lượt
                  </button>
                  <button type="button" className="btn btn-ghost btn-sm" disabled={busy} onClick={handleCreateAsStandard}>
                    Tạo plan Standard
                  </button>
                </div>
              </div>
            </div>
          ) : (
            <div className="tier-note">
              <Icon name="premium" size={18} />
              <span>
                Bạn còn <strong>{credits ?? '…'}</strong> lượt Premium. Tạo plan sẽ trừ 1 lượt (quyền lợi gắn với plan, dùng vĩnh viễn cho cả nhóm).{' '}
                <button type="button" className="tier-inline-link" onClick={goToBuyCredits}>Mua thêm lượt</button>
              </span>
            </div>
          )
        ) : (
          <div className="tier-note">
            <Icon name="wallet" size={18} />
            <span>Plan Standard miễn phí không giới hạn, chỉ có chi phí dự tính. Cần quãng đường, tính chi phí thực tế, trợ lý AI thì chọn Premium.</span>
          </div>
        )}

        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={handleCancel}>Hủy</button>
          <button type="submit" className="btn btn-primary" disabled={busy}>
            {busy ? 'Đang tạo...' : form.plan_tier === 'premium' ? 'Tạo plan Premium' : 'Tạo plan'}
          </button>
        </div>
      </form>

      <aside className="create-aside">
        <div className="preview-card">
          <span className="plan-tag">Xem trước thẻ plan</span>
          <div className="preview-cover">
            {preview ? <img src={preview} alt="Xem trước ảnh bìa" /> : 'ẢNH'}
          </div>
          <div className="preview-badges">
            <span className={`badge ${form.plan_tier === 'premium' ? 'badge-public' : 'badge-teal'}`}>
              {PLAN_TIER_LABELS[form.plan_tier]}
            </span>
            <span className="badge">{VISIBILITY_LABELS[form.visibility]}</span>
          </div>
          <strong>{form.title || 'Tên plan'}</strong>
          <small>{form.destination || 'Điểm đến'}</small>
        </div>
        <div className="hint-card">
          <strong>Sau khi tạo plan</strong>
          <ul>
            <li>Bạn là trưởng nhóm và nhận mã mời cố định.</li>
            <li>Mỗi ngày tương ứng một route, đã được tạo sẵn.</li>
            <li>Thêm địa điểm vào từng route ở màn chi tiết.</li>
          </ul>
        </div>
      </aside>

      {noCreditsModalOpen && (
        <Modal title="Bạn đã hết lượt tạo plan Premium" onClose={() => setNoCreditsModalOpen(false)}>
          <p className="no-credits-lead">
            Tài khoản của bạn hiện còn <strong>{credits ?? 0} lượt</strong> Premium. Mỗi plan Premium tốn 1 lượt để tạo,
            dùng vĩnh viễn và mọi thành viên trong nhóm đều hưởng quyền lợi.
          </p>
          <p className="no-credits-note">
            Toàn bộ thông tin plan bạn đã nhập sẽ được giữ nguyên. Bạn muốn mua thêm lượt rồi quay lại hay tạo plan Standard miễn phí?
          </p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setNoCreditsModalOpen(false)}>
              Đóng
            </button>
            <button type="button" className="btn btn-ghost" disabled={busy} onClick={handleCreateAsStandard}>
              Tạo plan Standard
            </button>
            <button type="button" className="btn btn-primary" onClick={goToBuyCredits}>
              Mua lượt
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}
