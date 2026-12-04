import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { useAuth } from '../contexts/AuthContext';
import { planService } from '../services/planService';
import { PLAN_TIERS, PLAN_TYPES, VISIBILITIES } from '../constants/enums';
import { PLAN_TIER_LABELS, PLAN_TYPE_LABELS, VISIBILITY_LABELS } from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';

const empty = {
  title: '', destination: '', type: 'nghi_duong', start_date: '', end_date: '',
  description: '', visibility: 'private', plan_tier: 'standard',
};

const TIER_HINTS = {
  standard: { desc: 'Chi phí dự tính.', ai: 'Trợ lý AI: 5 tin nhắn/plan.' },
  premium: { desc: 'Quãng đường, chi phí thực tế.', ai: 'Trợ lý AI: 40 tin/plan, tối đa 15 tin/ngày.' },
};

export default function PlanCreate() {
  const navigate = useNavigate();
  const { user, fetchCurrentUser } = useAuth();
  const [form, setForm] = useState(empty);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [photo, setPhoto] = useState(null);
  const [preview, setPreview] = useState('');

  // Đăng nhập trả user không kèm stats -> lấy /auth/me để có số lượt chính xác.
  const credits = user?.stats?.premium_credits;
  useEffect(() => { if (!user?.stats) fetchCurrentUser(); }, [user?.stats, fetchCurrentUser]);

  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const set = (key, value) => setForm((prev) => ({ ...prev, [key]: value }));

  const choosePhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      if (preview) URL.revokeObjectURL(preview);
      setPhoto(file);
      setPreview(file ? URL.createObjectURL(file) : '');
      setError('');
    } catch (err) {
      event.target.value = '';
      setError(err.message);
    }
  };

  const submit = async (event) => {
    event.preventDefault();
    if (!form.title.trim() || !form.destination.trim()) {
      setError('Vui lòng nhập tên plan và điểm đến.');
      return;
    }
    if (form.start_date && form.end_date && form.end_date < form.start_date) {
      setError('Ngày kết thúc phải sau ngày bắt đầu.');
      return;
    }
    if (form.plan_tier === 'premium' && credits !== undefined && credits < 1) {
      setError('Bạn chưa có lượt Premium. Hãy mua lượt trước khi tạo plan Premium.');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const plan = await planService.create({
        ...form,
        start_date: form.start_date || null,
        end_date: form.end_date || null,
      });
      if (photo) {
        try {
          await planService.uploadPhoto(plan.id, photo);
        } catch (uploadErr) {
          console.warn('Plan đã tạo nhưng upload ảnh thất bại:', uploadErr.message);
        }
      }
      if (form.plan_tier === 'premium') fetchCurrentUser();
      navigate(`/plans/${plan.id}`);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-shell create-layout">
      <form className="create-form" onSubmit={submit}>
        <h2>Tạo plan mới</h2>
        <p className="page-hint">Nhập thông tin cơ bản. Bạn sẽ thêm route và địa điểm ở bước tiếp theo.</p>
        {error && <div className="inline-error">{error}</div>}

        <label className="field"><span>Tên plan *</span>
          <input value={form.title} onChange={(e) => set('title', e.target.value)} placeholder="3 ngày 2 đêm Phú Quốc" required />
        </label>
        <label className="field"><span>Điểm đến *</span>
          <input value={form.destination} onChange={(e) => set('destination', e.target.value)} placeholder="Phú Quốc, Kiên Giang" required />
        </label>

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
          <label className="field"><span>Ngày bắt đầu</span><input type="date" value={form.start_date} onChange={(e) => set('start_date', e.target.value)} /></label>
          <label className="field"><span>Ngày kết thúc</span><input type="date" value={form.end_date} onChange={(e) => set('end_date', e.target.value)} /></label>
        </div>

        <label className="field"><span>Mô tả</span>
          <textarea rows="4" value={form.description} onChange={(e) => set('description', e.target.value)} placeholder="Giới thiệu ngắn về chuyến đi..." />
        </label>
        <label className="field"><span>Ảnh bìa từ máy (jpg/png/webp, tối đa 5MB)</span>
          <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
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
          <legend>Loại plan *</legend>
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
          <div className="tier-note">
            <Icon name="premium" size={18} />
            <span>
              Bạn còn <strong>{credits ?? '—'}</strong> lượt Premium. Tạo plan sẽ trừ 1 lượt.{' '}
              <Link to="/premium">Mua thêm lượt</Link>
            </span>
          </div>
        ) : (
          <div className="tier-note">
            <Icon name="wallet" size={18} />
            <span>Plan Standard miễn phí, chỉ có chi phí dự tính. Cần quãng đường và chi phí thực tế thì chọn Premium.</span>
          </div>
        )}

        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={() => navigate(-1)}>Hủy</button>
          <button type="submit" className="btn btn-primary" disabled={busy}>
            {busy ? 'Đang tạo...' : form.plan_tier === 'premium' ? 'Tạo plan Premium' : 'Tạo plan'}
          </button>
        </div>
      </form>

      <aside className="create-aside">
        <div className="preview-card">
          <span className="plan-tag">Xem trước thẻ plan</span>
          <div className="preview-cover">ẢNH</div>
          <strong>{form.title || 'Tên plan'}</strong>
          <small>{form.destination || 'Điểm đến'}</small>
        </div>
        <div className="hint-card">
          <strong>Sau khi tạo plan</strong>
          <ul>
            <li>Bạn là trưởng nhóm và nhận mã mời cố định.</li>
            <li>Mỗi ngày tương ứng một route, đã được tạo sẵn.</li            >
            <li>Thêm địa điểm vào từng route ở màn chi tiết.</li>
          </ul>
        </div>
      </aside>
    </div>
  );
}
