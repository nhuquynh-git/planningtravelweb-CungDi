import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { aiPlannerService } from '../services/aiPlannerService';
import { locationService } from '../services/locationService';
import Icon from './Icons';
import TravelPlanAssistant from './TravelPlanAssistant';

const INITIAL_TRIP = {
  destination: '',
  days: '3',
  travelers: '2',
  budget_vnd: '',
  start_date: '',
  interests: '',
};

const CATEGORY_LABELS = {
  di_chuyen: 'Di chuyển',
  noi_o: 'Nghỉ ngơi / lưu trú',
  an_uong: 'Ăn uống',
  ca_phe: 'Cà phê',
  vui_choi: 'Tham quan / vui chơi',
  mua_sam: 'Mua sắm',
};

const VND = new Intl.NumberFormat('vi-VN', {
  style: 'currency',
  currency: 'VND',
  maximumFractionDigits: 0,
});

function toApiTrip(trip) {
  return {
    ...trip,
    days: Number(trip.days),
    travelers: Number(trip.travelers),
    budget_vnd: trip.budget_vnd === '' ? null : Number(trip.budget_vnd),
    start_date: trip.start_date || null,
  };
}

function fromApiTrip(trip) {
  return {
    destination: trip.destination,
    days: String(trip.days),
    travelers: String(trip.travelers),
    budget_vnd: trip.budget_vnd === null ? '' : String(trip.budget_vnd),
    start_date: trip.start_date || '',
    interests: trip.interests || '',
  };
}

export default function TravelSmartPlan() {
  const navigate = useNavigate();
  const { user } = useAuth();
  const [mode, setMode] = useState('create');
  const [trip, setTrip] = useState(INITIAL_TRIP);
  const [itinerary, setItinerary] = useState(null);
  const [instruction, setInstruction] = useState('');
  const [draftId, setDraftId] = useState('');
  const [savedPlanId, setSavedPlanId] = useState(null);
  const [draftsByUser, setDraftsByUser] = useState({});
  const [conversion, setConversion] = useState(null);
  const [locationMappings, setLocationMappings] = useState({});
  const [locationQueries, setLocationQueries] = useState({});
  const [locationOptions, setLocationOptions] = useState({});
  const [locationSearchBusy, setLocationSearchBusy] = useState({});
  const [isPlanning, setIsPlanning] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [isConverting, setIsConverting] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const requestRef = useRef(null);
  const bottomRef = useRef(null);
  const drafts = user?.id ? draftsByUser[user.id] ?? [] : [];
  const isLoadingDrafts = Boolean(
    user?.id && !Object.prototype.hasOwnProperty.call(draftsByUser, user.id),
  );

  useEffect(() => () => requestRef.current?.abort(), []);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [itinerary, error, notice]);

  useEffect(() => {
    if (!user?.id) return undefined;

    let active = true;
    aiPlannerService.drafts()
      .then(({ drafts: savedDrafts }) => {
        if (active) {
          setDraftsByUser((current) => ({ ...current, [user.id]: savedDrafts }));
        }
      })
      .catch((requestError) => {
        if (active) setError(requestError.message);
      });

    return () => { active = false; };
  }, [user?.id]);

  const updateTrip = (event) => {
    const { name, value } = event.target;
    setTrip((current) => ({ ...current, [name]: value }));
    setConversion(null);
    setError('');
    setNotice('');
  };

  const createItinerary = async (event) => {
    event.preventDefault();
    if (isPlanning) return;

    requestRef.current?.abort();
    const controller = new AbortController();
    requestRef.current = controller;
    setIsPlanning(true);
    setError('');
    setNotice('');
    setDraftId('');
    setSavedPlanId(null);
    setConversion(null);

    try {
      const result = await aiPlannerService.generate({
        action: 'generate',
        trip: toApiTrip(trip),
      }, { signal: controller.signal });
      if (controller.signal.aborted) return;
      setTrip(fromApiTrip(result.trip));
      setItinerary(result.itinerary);
      setInstruction('');
      setConversion(null);
    } catch (requestError) {
      if (!controller.signal.aborted) setError(requestError.message);
    } finally {
      if (requestRef.current === controller) {
        requestRef.current = null;
        setIsPlanning(false);
      }
    }
  };

  const optimizeItinerary = async (event) => {
    event.preventDefault();
    if (!itinerary || !instruction.trim() || isPlanning) return;

    requestRef.current?.abort();
    const controller = new AbortController();
    requestRef.current = controller;
    setIsPlanning(true);
    setError('');
    setNotice('');

    try {
      const result = await aiPlannerService.generate({
        action: 'optimize',
        trip: toApiTrip(trip),
        itinerary,
        instruction: instruction.trim(),
      }, { signal: controller.signal });
      if (controller.signal.aborted) return;
      setTrip(fromApiTrip(result.trip));
      setItinerary(result.itinerary);
      setInstruction('');
      setConversion(null);
      setNotice(draftId ? 'Bản nháp đã lưu chưa được cập nhật.' : '');
    } catch (requestError) {
      if (!controller.signal.aborted) setError(requestError.message);
    } finally {
      if (requestRef.current === controller) {
        requestRef.current = null;
        setIsPlanning(false);
      }
    }
  };

  const loadDraft = async (event) => {
    const id = event.target.value;
    setDraftId(id);
    setSavedPlanId(null);
    setConversion(null);
    setError('');
    setNotice('');
    if (!id) {
      setItinerary(null);
      setTrip(INITIAL_TRIP);
      return;
    }

    setIsSaving(true);
    try {
      const saved = await aiPlannerService.draft(id);
      setTrip(fromApiTrip(saved.trip));
      setItinerary(saved.itinerary);
      setSavedPlanId(saved.plan_id ?? null);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsSaving(false);
    }
  };

  const saveItinerary = async () => {
    if (!itinerary || !user?.id || isSaving) return;

    setIsSaving(true);
    setError('');
    setNotice('');
    const payload = { trip: toApiTrip(trip), itinerary };

    try {
      const saved = draftId
        ? await aiPlannerService.updateDraft(draftId, payload)
        : await aiPlannerService.saveDraft(payload);
      setDraftId(String(saved.id));
      setSavedPlanId(saved.plan_id ?? null);
      const result = await aiPlannerService.drafts();
      setDraftsByUser((current) => ({ ...current, [user.id]: result.drafts }));
      setNotice('Đã lưu lịch trình vào tài khoản. Đây là bản nháp AI, chưa tạo plan.');
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsSaving(false);
    }
  };

  const beginPlanConversion = async () => {
    if (!itinerary || !user?.id || isSaving || savedPlanId) return;

    setIsSaving(true);
    setError('');
    setNotice('');
    setConversion(null);
    try {
      const payload = { trip: toApiTrip(trip), itinerary };
      const saved = draftId
        ? await aiPlannerService.updateDraft(draftId, payload)
        : await aiPlannerService.saveDraft(payload);
      const nextDraftId = String(saved.id);
      setDraftId(nextDraftId);
      setSavedPlanId(saved.plan_id ?? null);
      const result = await aiPlannerService.drafts();
      setDraftsByUser((current) => ({ ...current, [user.id]: result.drafts }));

      const preview = await aiPlannerService.draftConversionPreview(nextDraftId);
      if (preview.plan_id) {
        setSavedPlanId(preview.plan_id);
        setNotice('Bản nháp này đã được chuyển thành plan.');
      } else {
        setConversion(preview);
        setLocationMappings(Object.fromEntries(
          preview.activities.map((activity) => [
            activity.key,
            activity.location_id === null ? '' : String(activity.location_id),
          ]),
        ));
        setLocationQueries(Object.fromEntries(
          preview.activities
            .filter((activity) => activity.location_id === null)
            .map((activity) => [
              activity.key,
              [activity.name, activity.area].filter(Boolean).join(' '),
            ]),
        ));
        setLocationOptions({});
      }
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsSaving(false);
    }
  };

  const searchConversionLocations = async (activityKey) => {
    const query = (locationQueries[activityKey] ?? '').trim();
    if (!query || locationSearchBusy[activityKey]) return;

    setLocationSearchBusy((current) => ({ ...current, [activityKey]: true }));
    setError('');
    try {
      const result = await locationService.directory({
        q: query,
        page: 1,
        per_page: 12,
        sort: 'name',
      });
      setLocationOptions((current) => ({
        ...current,
        [activityKey]: result.locations ?? [],
      }));
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setLocationSearchBusy((current) => ({ ...current, [activityKey]: false }));
    }
  };

  const convertDraftToPlan = async () => {
    if (!draftId || !conversion || isConverting || isSaving) return;
    const locations = conversion.activities.map((activity) => ({
      day_number: activity.day_number,
      activity_index: activity.activity_index,
      location_id: Number(locationMappings[activity.key]),
    }));
    if (locations.some((location) => !Number.isInteger(location.location_id) || location.location_id < 1)) {
      setError('Hãy ghép mọi hoạt động với địa điểm đã duyệt trước khi tạo plan.');
      return;
    }

    setIsConverting(true);
    setError('');
    setNotice('');
    try {
      const result = await aiPlannerService.convertDraftToPlan(draftId, { locations });
      setSavedPlanId(result.plan_id);
      setConversion(null);
      setDraftsByUser((current) => ({
        ...current,
        [user.id]: (current[user.id] ?? []).map((draft) => (
          String(draft.id) === draftId ? { ...draft, plan_id: result.plan_id } : draft
        )),
      }));
      setNotice(result.already_created ? 'Bản nháp đã được chuyển thành plan.' : 'Đã tạo plan riêng tư từ bản nháp.');
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsConverting(false);
    }
  };

  const discardDraft = async () => {
    if (!draftId || isSaving || savedPlanId) return;

    setIsSaving(true);
    setError('');
    setNotice('');
    try {
      await aiPlannerService.discardDraft(draftId);
      setDraftsByUser((current) => ({
        ...current,
        [user.id]: current[user.id].filter((draft) => String(draft.id) !== draftId),
      }));
      setDraftId('');
      setSavedPlanId(null);
      setConversion(null);
      setItinerary(null);
      setTrip(INITIAL_TRIP);
      setNotice('Đã xóa lịch trình đã lưu.');
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="travel-smart-plan">
      <div className="travel-smart-plan__intro">
        <span className="travel-smart-plan__icon" aria-hidden="true"><Icon name="calendar" /></span>
        <div>
          <h2>{mode === 'edit' ? 'Chỉnh plan cùng AI' : 'Lên lịch trình cùng AI'}</h2>
          <p>
            {mode === 'edit'
              ? 'Trao đổi với AI, xem trước đề xuất rồi chọn áp dụng vào plan.'
              : 'Cho biết điểm đến và sở thích; Cùng Đi AI sẽ sắp xếp gợi ý theo ngày.'}
          </p>
        </div>
      </div>

      <div className="travel-smart-plan__modes" role="group" aria-label="Chế độ Smart Plan">
        <button
          type="button"
          aria-pressed={mode === 'create'}
          onClick={() => setMode('create')}
        >
          Tạo lịch trình
        </button>
        <button
          type="button"
          aria-pressed={mode === 'edit'}
          onClick={() => setMode('edit')}
        >
          Chỉnh plan hiện có
        </button>
      </div>

      {!user?.id ? (
        <p className="travel-smart-plan__login">
          <button type="button" onClick={() => navigate('/login')}>Đăng nhập</button> để sử dụng AI Chatbox và Smart Plan.
        </p>
      ) : mode === 'edit' ? (
        <TravelPlanAssistant user={user} />
      ) : (
        <>
        <div className="travel-smart-plan__saved">
          <label htmlFor="travel-smart-plan-saved">Lịch trình đã lưu</label>
          <select
            id="travel-smart-plan-saved"
            value={draftId}
            onChange={loadDraft}
            disabled={isLoadingDrafts || isSaving}
          >
            <option value="">
              {isLoadingDrafts ? 'Đang tải...' : drafts.length ? 'Chọn lịch trình' : 'Chưa có lịch trình đã lưu'}
            </option>
            {drafts.map((draft) => (
              <option key={draft.id} value={draft.id}>
                {draft.title} · {draft.destination}{draft.plan_id ? ' · Đã tạo plan' : ''}
              </option>
            ))}
          </select>
          {draftId && savedPlanId ? (
            <button type="button" onClick={() => navigate(`/plans/${savedPlanId}`)}>
              Mở plan
            </button>
          ) : draftId ? (
            <button type="button" className="travel-smart-plan__discard" onClick={discardDraft} disabled={isSaving}>
              Xóa bản đã lưu
            </button>
          ) : null}
        </div>

      <form className="travel-smart-plan__form" onSubmit={createItinerary}>
        <label>
          Điểm đến *
          <input
            name="destination"
            value={trip.destination}
            onChange={updateTrip}
            maxLength={120}
            placeholder="Ví dụ: Đà Lạt"
            required
          />
        </label>
        <div className="travel-smart-plan__form-row">
          <label>
            Số ngày *
            <input name="days" type="number" min="1" max="14" value={trip.days} onChange={updateTrip} required />
          </label>
          <label>
            Số người
            <input name="travelers" type="number" min="1" max="30" value={trip.travelers} onChange={updateTrip} required />
          </label>
        </div>
        <div className="travel-smart-plan__form-row">
          <label>
            Ngày bắt đầu
            <input name="start_date" type="date" value={trip.start_date} onChange={updateTrip} />
          </label>
          <label>
            Ngân sách (VND)
            <input
              name="budget_vnd"
              type="number"
              min="0"
              max="1000000000"
              step="10000"
              value={trip.budget_vnd}
              onChange={updateTrip}
              placeholder="Không bắt buộc"
            />
          </label>
        </div>
        <label>
          Sở thích / yêu cầu
          <textarea
            name="interests"
            rows="2"
            maxLength={1000}
            value={trip.interests}
            onChange={updateTrip}
            placeholder="Ẩm thực địa phương, thiên nhiên, đi cùng trẻ nhỏ..."
          />
        </label>
        <button className="travel-smart-plan__primary" type="submit" disabled={isPlanning || isSaving}>
          <Icon name="calendar" size={17} />
          {isPlanning ? 'Đang tạo lịch trình...' : itinerary ? 'Tạo lịch trình mới' : 'Tạo lịch trình'}
        </button>
      </form>

      {isPlanning && <p className="travel-smart-plan__status" role="status">Cùng Đi AI đang sắp xếp chuyến đi…</p>}
      {error && <p className="travel-chatbot__error" role="alert">{error}</p>}
      {notice && <p className="travel-smart-plan__notice" role="status">{notice}</p>}

      {itinerary && (
        <section className="travel-smart-plan__itinerary" aria-label="Lịch trình được đề xuất">
          <header>
            <div>
              <span className="travel-smart-plan__eyebrow">LỊCH TRÌNH ĐỀ XUẤT</span>
              <h3>{itinerary.title}</h3>
              <p>{itinerary.destination} · {itinerary.days.length} ngày</p>
            </div>
            <strong>{VND.format(itinerary.estimated_total_vnd)}</strong>
          </header>
          <p className="travel-smart-plan__budget-note">{itinerary.budget_note}</p>
          {savedPlanId && (
            <button type="button" className="travel-smart-plan__save" onClick={() => navigate(`/plans/${savedPlanId}`)}>
              Mở plan đã tạo
            </button>
          )}

          {itinerary.days.map((day) => (
            <article className="travel-smart-plan__day" key={day.day_number}>
              <h4>Ngày {day.day_number} <span>{day.focus}</span></h4>
              <ol>
                {day.activities.map((activity, index) => (
                  <li key={`${activity.time}-${index}`}>
                    <time>{activity.time}</time>
                    <div className="travel-smart-plan__activity">
                      <div className="travel-smart-plan__activity-heading">
                        <strong>{activity.name}</strong>
                        <span>{CATEGORY_LABELS[activity.category]}</span>
                      </div>
                      {activity.description && <p>{activity.description}</p>}
                      {activity.area && <small>{activity.area}</small>}
                      {activity.travel_note && <small>{activity.travel_note}</small>}
                    </div>
                    <b>{activity.estimated_cost_vnd === null ? '—' : VND.format(activity.estimated_cost_vnd)}</b>
                  </li>
                ))}
              </ol>
            </article>
          ))}

          {itinerary.route_notes.length > 0 && (
            <div className="travel-smart-plan__route-notes">
              <strong>Gợi ý sắp xếp</strong>
              <ul>{itinerary.route_notes.map((note) => <li key={note}>{note}</li>)}</ul>
            </div>
          )}

          <p className="travel-smart-plan__disclaimer">
            Chi phí và địa điểm chỉ mang tính tham khảo; hãy xác minh giá, giờ mở cửa và đường đi trước chuyến đi.
          </p>

          {conversion && (
            <section className="travel-smart-plan__conversion" aria-label="Ghép địa điểm cho plan">
              <h4>Ghép hoạt động với danh bạ địa điểm</h4>
              <p>
                Tên khớp duy nhất đã được chọn tự động. Với hoạt động còn lại, hãy chọn địa điểm đã duyệt;
                plan chỉ được tạo khi ghép đủ.
              </p>
              {conversion.activities.map((activity) => (
                <fieldset className="travel-smart-plan__mapping" key={activity.key}>
                  <legend>Ngày {activity.day_number} · {activity.time} · {activity.name}</legend>
                  {activity.location_id ? (
                    <p>
                      Đã khớp: <strong>{activity.location_name}</strong>
                      {activity.address ? ` · ${activity.address}` : ''}
                    </p>
                  ) : (
                    <>
                      <label htmlFor={`location-query-${activity.key}`}>Tìm địa điểm đã duyệt</label>
                      <div className="travel-smart-plan__mapping-search">
                        <input
                          id={`location-query-${activity.key}`}
                          value={locationQueries[activity.key] ?? ''}
                          onChange={(event) => setLocationQueries((current) => ({
                            ...current,
                            [activity.key]: event.target.value,
                          }))}
                          maxLength={255}
                        />
                        <button
                          type="button"
                          onClick={() => searchConversionLocations(activity.key)}
                          disabled={locationSearchBusy[activity.key]}
                        >
                          {locationSearchBusy[activity.key] ? 'Đang tìm...' : 'Tìm'}
                        </button>
                      </div>
                      <div className="travel-smart-plan__mapping-options">
                        {(locationOptions[activity.key] ?? []).map((location) => (
                          <label key={location.id}>
                            <input
                              type="radio"
                              name={`location-${activity.key}`}
                              checked={locationMappings[activity.key] === String(location.id)}
                              onChange={() => setLocationMappings((current) => ({
                                ...current,
                                [activity.key]: String(location.id),
                              }))}
                            />
                            <span>
                              <strong>{location.name}</strong>
                              {location.address && <small>{location.address}</small>}
                            </span>
                          </label>
                        ))}
                        {locationOptions[activity.key]?.length === 0 && (
                          <small>Chưa có kết quả. Hãy thử từ khóa khác.</small>
                        )}
                      </div>
                    </>
                  )}
                </fieldset>
              ))}
              <div className="travel-smart-plan__conversion-actions">
                <button type="button" onClick={() => setConversion(null)} disabled={isConverting}>
                  Hủy
                </button>
                <button
                  type="button"
                  className="travel-smart-plan__primary"
                  onClick={convertDraftToPlan}
                  disabled={isConverting || isSaving || conversion.activities.some(
                    (activity) => !locationMappings[activity.key],
                  )}
                >
                  {isConverting ? 'Đang tạo plan...' : 'Tạo plan riêng tư'}
                </button>
              </div>
            </section>
          )}

          {!savedPlanId && (
          <form className="travel-smart-plan__optimize" onSubmit={optimizeItinerary}>
            <label htmlFor="travel-smart-plan-instruction">Muốn chỉnh sửa lịch trình?</label>
            <textarea
              id="travel-smart-plan-instruction"
              rows="2"
              maxLength={1000}
              value={instruction}
              onChange={(event) => setInstruction(event.target.value)}
              placeholder="Ví dụ: giảm chi phí, thêm hoạt động cho trẻ nhỏ..."
              required
            />
            <button type="submit" disabled={isPlanning || isSaving || !instruction.trim()}>
              {isPlanning ? 'Đang tối ưu...' : 'Tối ưu lịch trình'}
            </button>
          </form>
          )}

          {user?.id && !savedPlanId && (
            <button
              className="travel-smart-plan__save"
              type="button"
              onClick={saveItinerary}
              disabled={isPlanning || isSaving}
            >
              <Icon name="bookmark" size={16} />
              {isSaving ? 'Đang lưu...' : draftId ? 'Cập nhật bản đã lưu' : 'Lưu lịch trình'}
            </button>
          )}
          {user?.id && !savedPlanId && (
            <button
              className="travel-smart-plan__save"
              type="button"
              onClick={beginPlanConversion}
              disabled={isPlanning || isSaving || isConverting}
            >
              {isSaving ? 'Đang chuẩn bị...' : 'Tạo plan từ bản nháp'}
            </button>
          )}
        </section>
      )}
        </>
      )}
      <div ref={bottomRef} />
    </div>
  );
}
