import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import heroImage from '../assets/beach-banner.jpg';
import Icon from '../components/Icons';
import PlanCard from '../components/PlanCard';
import Pagination from '../components/Pagination';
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
  { value: '1000000', label: 'Dưới 1.000.000đ' },
  { value: '2000000', label: 'Dưới 2.000.000đ' },
  { value: '5000000', label: 'Dưới 5.000.000đ' },
  { value: '10000000', label: 'Dưới 10.000.000đ' },
];

const DURATIONS = [
  { value: '', label: 'Mọi thời lượng' },
  { value: '2', label: '2 ngày 1 đêm' },
  { value: '3', label: '3 ngày 2 đêm' },
  { value: '7', label: '1 tuần' },
  { value: '14', label: '2 tuần' },
  { value: '30', label: '1 tháng' },
];

const SORT_OPTIONS = [
  { value: 'newest', label: 'Mới nhất' },
  { value: 'likes', label: 'Nhiều lượt thích' },
  { value: 'budget', label: 'Giá thấp đến cao' },
];
const EMPTY_PAGINATION = { page: 1, per_page: 24, total: 0, pages: 0 };

export default function Home() {
  const navigate = useNavigate();
  const [plans, setPlans] = useState([]);
  const [visiblePlans, setVisiblePlans] = useState([]);
  const [pagination, setPagination] = useState(EMPTY_PAGINATION);
  const [initialPagination, setInitialPagination] = useState(EMPTY_PAGINATION);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [searchError, setSearchError] = useState('');
  const [searching, setSearching] = useState(false);
  const [draftFilters, setDraftFilters] = useState(EMPTY_FILTERS);
  const [appliedFilters, setAppliedFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const requestId = useRef(0);

  useEffect(() => {
    let alive = true;
    planService.explore({ page: 1 })
      .then((data) => {
        if (alive) {
          setPlans(data.plans ?? []);
          setVisiblePlans(data.plans ?? []);
          setPagination(data.pagination ?? EMPTY_PAGINATION);
          setInitialPagination(data.pagination ?? EMPTY_PAGINATION);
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
      setPagination(EMPTY_PAGINATION);
      setPage(1);
      setSearchError('Mã plan phải là một số nguyên dương.');
      setSearching(false);
      return;
    }

    const currentRequestId = ++requestId.current;
    setSearching(true);
    try {
      const data = await planService.explore({ ...nextFilters, page: 1 });
      if (currentRequestId === requestId.current) {
        setVisiblePlans(data.plans ?? []);
        setPagination(data.pagination ?? EMPTY_PAGINATION);
        setPage(1);
      }
    } catch (err) {
      if (currentRequestId === requestId.current) {
        setSearchError(err.message);
        setVisiblePlans([]);
        setPagination(EMPTY_PAGINATION);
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
    setPagination(initialPagination);
    setPage(1);
    setSearchError('');
    setSearching(false);
  };

  const goToPage = async (targetPage) => {
    const currentRequestId = ++requestId.current;
    setSearching(true);
    setSearchError('');
    try {
      const data = await planService.explore({ ...appliedFilters, page: targetPage });
      if (currentRequestId === requestId.current) {
        setVisiblePlans(data.plans ?? []);
        setPagination(data.pagination ?? EMPTY_PAGINATION);
        setPage(targetPage);
      }
    } catch (err) {
      if (currentRequestId === requestId.current) setSearchError(err.message);
    } finally {
      if (currentRequestId === requestId.current) setSearching(false);
    }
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

              <DropdownFilter
                id="plan-type"
                label="Loại hình du lịch"
                value={draftFilters.type}
                options={[
                  { value: '', label: 'Tất cả loại hình' },
                  ...PLAN_TYPES.map((type) => ({ value: type, label: PLAN_TYPE_LABELS[type] || type })),
                ]}
                onChange={(value) => setDraftFilters((previous) => ({ ...previous, type: value }))}
              />
              <DropdownFilter
                id="plan-budget"
                label="Ngân sách mỗi người mỗi ngày"
                value={draftFilters.budget}
                options={BUDGETS}
                onChange={(value) => setDraftFilters((previous) => ({ ...previous, budget: value }))}
              />
              <DropdownFilter
                id="plan-duration"
                label="Thời gian"
                value={draftFilters.duration}
                options={DURATIONS}
                onChange={(value) => setDraftFilters((previous) => ({ ...previous, duration: value }))}
              />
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
              {pagination.total} hành trình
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
          <>
            <div className="plan-grid">
              {visiblePlans.map((plan) => <PlanCard key={plan.id} plan={plan} />)}
            </div>
            <Pagination pagination={{ ...pagination, page }} onChange={goToPage} />
          </>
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

function DropdownFilter({ id, label, options, value, onChange }) {
  const [open, setOpen] = useState(false);
  const containerRef = useRef(null);
  const triggerRef = useRef(null);
  const selected = options.find((option) => option.value === value) ?? options[0];

  useEffect(() => {
    if (!open) return undefined;
    const closeOnOutsideOrEscape = (event) => {
      if (event.type === 'keydown' && event.key === 'Escape') {
        setOpen(false);
        triggerRef.current?.focus();
      } else if (event.type === 'pointerdown' && !containerRef.current?.contains(event.target)) {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', closeOnOutsideOrEscape);
    document.addEventListener('keydown', closeOnOutsideOrEscape);
    return () => {
      document.removeEventListener('pointerdown', closeOnOutsideOrEscape);
      document.removeEventListener('keydown', closeOnOutsideOrEscape);
    };
  }, [open]);

  return (
    <div className="field home-filter-dropdown" ref={containerRef}>
      <span>{label}</span>
      <button
        ref={triggerRef}
        type="button"
        className="filter-dropdown-trigger"
        aria-label={`${label}: ${selected.label}`}
        aria-expanded={open}
        aria-controls={`${id}-options`}
        onClick={() => setOpen((current) => !current)}
      >
        {selected.label}
        <Icon name="down" size={16} aria-hidden="true" />
      </button>
      {open && (
        <div id={`${id}-options`} className="filter-dropdown-options" role="group" aria-label={`Chọn ${label}`}>
          {options.map((option) => (
            <button
              key={option.value || 'all'}
              type="button"
              className={`filter-dropdown-option ${value === option.value ? 'is-selected' : ''}`}
              aria-pressed={value === option.value}
              onClick={() => {
                onChange(option.value);
                setOpen(false);
                triggerRef.current?.focus();
              }}
            >
              {option.label}
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
