import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import heroImage from '../assets/beach-banner.jpg';
import Icon from '../components/Icons';
import PlanCard from '../components/PlanCard';
import { EmptyState, LoadingStatus } from '../components';
import { planService } from '../services/planService';
import { PLAN_TYPES } from '../constants/enums';
import { PLAN_TYPE_LABELS } from '../constants/labels';
import './Home.css';

const EMPTY_FILTERS = {
  destination: '',
  type: '',
  budget: '',
  duration: '',
  id: '',
  sort: 'newest',
};

const BUDGETS = [
  { value: '', label: 'Mọi ngân sách' },
  { value: '250000', label: 'Dưới 250.000đ' },
  { value: '500000', label: 'Dưới 500.000đ' },
  { value: '1000000', label: 'Dưới 1.000.000đ' },
];

const DURATIONS = [
  { value: '', label: 'Mọi thời lượng' },
  { value: '2', label: '2 ngày 1 đêm' },
  { value: '3-4', label: '3–4 ngày' },
  { value: '5+', label: 'Từ 5 ngày' },
];

const SORT_OPTIONS = [
  { value: 'newest', label: 'Mới nhất' },
  { value: 'likes', label: 'Nhiều lượt thích' },
  { value: 'budget', label: 'Giá thấp đến cao' },
];

export default function Home() {
  const navigate = useNavigate();
  const [plans, setPlans] = useState([]);
  const [visiblePlans, setVisiblePlans] = useState([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [searchError, setSearchError] = useState('');
  const [searching, setSearching] = useState(false);
  const [draftFilters, setDraftFilters] = useState(EMPTY_FILTERS);
  const [appliedFilters, setAppliedFilters] = useState(EMPTY_FILTERS);
  const requestId = useRef(0);

  useEffect(() => {
    let alive = true;
    planService.explore()
      .then((rows) => {
        if (alive) {
          setPlans(rows);
          setVisiblePlans(rows);
        }
      })
      .catch((err) => { if (alive) setLoadError(err.message); })
      .finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; };
  }, []);

  const update = (key) => (event) => {
    setDraftFilters((previous) => ({ ...previous, [key]: event.target.value }));
  };

  const search = async (event) => {
    event.preventDefault();
    if (loading) return;
    const nextFilters = { ...draftFilters, id: draftFilters.id.trim() };
    setSearchError('');
    setAppliedFilters(nextFilters);

    if (nextFilters.id && !/^[1-9]\d*$/.test(nextFilters.id)) {
      requestId.current += 1;
      setVisiblePlans([]);
      setSearchError('Mã plan phải là một số nguyên dương.');
      setSearching(false);
      return;
    }

    const currentRequestId = ++requestId.current;
    setSearching(true);
    try {
      const rows = await planService.explore(nextFilters);
      if (currentRequestId === requestId.current) setVisiblePlans(rows);
    } catch (err) {
      if (currentRequestId === requestId.current) {
        setSearchError(err.message);
        setVisiblePlans([]);
      }
    } finally {
      if (currentRequestId === requestId.current) setSearching(false);
    }
  };

  const reset = () => {
    requestId.current += 1;
    setDraftFilters(EMPTY_FILTERS);
    setAppliedFilters(EMPTY_FILTERS);
    setVisiblePlans(plans);
    setSearchError('');
    setSearching(false);
  };

  return (
    <div className="home-page">
      <section
        className="home-hero"
        style={{ backgroundImage: `linear-gradient(90deg, rgba(7, 45, 54, .72), rgba(7, 45, 54, .16)), url(${heroImage})` }}
      >
        <div className="home-hero-inner">
          <div className="hero-copy">
            <span className="hero-eyebrow"><Icon name="compass" size={16} /> Cùng Đi khám phá</span>
            <h1>Đi đâu cũng vui,<br />miễn là đi cùng nhau.</h1>
            <p>Tìm cảm hứng cho chuyến đi tiếp theo từ những hành trình được chia sẻ bởi cộng đồng.</p>
          </div>

          <form className="search-panel" onSubmit={search}>
            <div className="search-grid">
              <label className="field">
                <span>Điểm đến</span>
                <span className="field-control">
                  <Icon name="pin" size={17} />
                  <input
                    value={draftFilters.destination}
                    onChange={update('destination')}
                    placeholder="Ví dụ: Vũng Tàu"
                    aria-label="Lọc theo điểm đến"
                  />
                </span>
              </label>

              <label className="field">
                <span>Loại hình du lịch</span>
                <select value={draftFilters.type} onChange={update('type')} aria-label="Lọc theo loại hình du lịch">
                  <option value="">Tất cả loại hình</option>
                  {PLAN_TYPES.map((type) => (
                    <option key={type} value={type}>{PLAN_TYPE_LABELS[type] || type}</option>
                  ))}
                </select>
              </label>

              <label className="field">
                <span>Ngân sách mỗi người mỗi ngày</span>
                <select value={draftFilters.budget} onChange={update('budget')} aria-label="Lọc theo ngân sách mỗi người mỗi ngày">
                  {BUDGETS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                </select>
              </label>

              <label className="field">
                <span>Thời gian</span>
                <select value={draftFilters.duration} onChange={update('duration')} aria-label="Lọc theo thời lượng chuyến đi">
                  {DURATIONS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                </select>
              </label>
            </div>

            <div className="search-toolbar">
              <label className="id-search">
                <Icon name="search" size={18} />
                <input
                  inputMode="numeric"
                  value={draftFilters.id}
                  onChange={update('id')}
                  placeholder="Tìm plan theo mã"
                  aria-label="Tìm plan theo mã"
                />
              </label>

              <fieldset className="sort-field">
                <legend>Sắp xếp</legend>
                <div className="sort-options">
                  {SORT_OPTIONS.map((option) => (
                    <button
                      key={option.value}
                      type="button"
                      className={`sort-chip ${draftFilters.sort === option.value ? 'is-selected' : ''}`}
                      aria-pressed={draftFilters.sort === option.value}
                      onClick={() => setDraftFilters((previous) => ({ ...previous, sort: option.value }))}
                    >
                      {option.label}
                    </button>
                  ))}
                </div>
              </fieldset>

              <button type="button" className="clear-filters" onClick={reset}>
                Xóa lọc
              </button>
            </div>

            <div className="search-actions">
              <button type="submit" className="search-submit" disabled={searching || loading}>
                <Icon name="search" size={19} />
                {searching ? 'Đang tìm…' : 'Tìm plan'}
              </button>
            </div>
          </form>
        </div>
      </section>

      <section className="home-section" aria-labelledby="home-results-title">
        <div className="home-section-heading">
          <div>
            <span className="section-eyebrow">Gợi ý dành cho bạn</span>
            <h2 id="home-results-title">Khám phá những chuyến đi</h2>
            <p>Ý tưởng hay cho cuối tuần, kỳ nghỉ và những cuộc hẹn bất chợt.</p>
          </div>
          {!loading && !loadError && (
            <span className="result-count" aria-live="polite">
              {visiblePlans.length} hành trình
            </span>
          )}
        </div>

        {loading && <LoadingStatus label="Đang tìm những hành trình thú vị…" />}
        {loadError && <div className="inline-error" role="alert">{loadError}</div>}
        {searchError && <div className="inline-error" role="alert">{searchError}</div>}

        {!loading && !loadError && searching && <LoadingStatus label="Đang tìm plan…" />}
        {!loading && !loadError && !searching && visiblePlans.length === 0 && (
          <EmptyState
            title={appliedFilters.id ? 'Không tìm thấy plan này' : 'Chưa tìm thấy hành trình phù hợp'}
            message={appliedFilters.id
              ? 'Kiểm tra lại mã plan hoặc thử tìm một hành trình khác.'
              : 'Thử đổi điểm đến, ngân sách hoặc thời lượng chuyến đi nhé.'}
          />
        )}

        {!loading && !loadError && !searching && visiblePlans.length > 0 && (
          <div className="plan-grid">
            {visiblePlans.map((plan) => <PlanCard key={plan.id} plan={plan} />)}
          </div>
        )}

        <aside className="home-ad" aria-label="Vị trí dành cho quảng cáo du lịch">
          <span className="ad-tag">Quảng cáo</span>
          <div>
            <strong>Góc dành cho những người mê xê dịch</strong>
            <p>Vị trí giới thiệu dịch vụ du lịch phù hợp với cộng đồng Cùng Đi.</p>
          </div>
          <span className="ad-note">Nội dung tài trợ sẽ được đánh dấu rõ ràng</span>
        </aside>

        <div className="home-cta">
          <div className="home-cta-icon"><Icon name="plus" size={21} /></div>
          <div>
            <strong>Đã có điểm đến trong đầu?</strong>
            <p>Tạo plan của riêng bạn và rủ mọi người cùng lên đường.</p>
          </div>
          <button type="button" className="create-plan-button" onClick={() => navigate('/plans/new')}>
            Tạo plan mới <Icon name="back" size={16} />
          </button>
        </div>
      </section>
    </div>
  );
}
