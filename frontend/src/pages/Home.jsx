import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import heroImage from '../assets/hero.png';
import Icon from '../components/Icons';
import PlanCard from '../components/PlanCard';
import { LoadingStatus, EmptyState } from '../components';
import { planService } from '../services/planService';
import { PLAN_TYPES } from '../constants/enums';
import { PLAN_TYPE_LABELS } from '../constants/labels';
import './Home.css';

const BUDGETS = [
  { value: '', label: 'Ngân sách' },
  { value: '1000000', label: 'Dưới 1.000.000' },
  { value: '3000000', label: 'Dưới 3.000.000' },
  { value: '10000000', label: 'Dưới 10.000.000' },
];

export default function Home() {
  const navigate = useNavigate();
  const [plans, setPlans] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [filters, setFilters] = useState({ destination: '', type: '', budget: '', id: '' });

  useEffect(() => {
    let alive = true;
    planService.explore()
      .then((rows) => { if (alive) setPlans(rows); })
      .catch((err) => { if (alive) setError(err.message); })
      .finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; };
  }, []);

  const visible = useMemo(() => plans.filter((plan) => {
    const destination = (plan.destination || plan.destination_name || '').toLowerCase();
    if (filters.destination && !destination.includes(filters.destination.toLowerCase())) return false;
    if (filters.type && plan.type !== filters.type) return false;
    if (filters.budget && Number(plan.estimated_total_cost ?? 0) > Number(filters.budget)) return false;
    if (filters.id && String(plan.id) !== filters.id.trim()) return false;
    return true;
  }), [plans, filters]);

  const update = (key) => (event) => setFilters((prev) => ({ ...prev, [key]: event.target.value }));
  const reset = () => setFilters({ destination: '', type: '', budget: '', id: '' });

  return (
    <div className="home-page">
      <section className="hero" style={{ backgroundImage: `linear-gradient(180deg, rgba(10,79,87,.15), rgba(10,79,87,.35)), url(${heroImage})` }}>
        <div className="search-panel">
          <div className="search-grid">
            <label className="field">
              <span>Điểm đến</span>
              <input value={filters.destination} onChange={update('destination')} placeholder="Vũng Tàu" aria-label="Điểm đến" />
            </label>
            <label className="field">
              <span>Loại hình du lịch</span>
              <select value={filters.type} onChange={update('type')} aria-label="Loại hình du lịch">
                <option value="">Du lịch giải trí</option>
                {PLAN_TYPES.map((type) => <option key={type} value={type}>{PLAN_TYPE_LABELS[type]}</option>)}
              </select>
            </label>
            <label className="field">
              <span>Ngân sách mỗi người</span>
              <select value={filters.budget} onChange={update('budget')} aria-label="Ngân sách">
                {BUDGETS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
              </select>
            </label>
          </div>
          <div className="search-row">
            <label className="id-search">
              <Icon name="search" size={18} />
              <input value={filters.id} onChange={update('id')} placeholder="Nhập plan id để tìm" aria-label="Tìm theo ID" />
            </label>
            <button type="button" className="btn btn-primary" onClick={() => navigate('/my-plans')}>Tạo plan mới</button>
            <button type="button" className="btn btn-ghost" onClick={reset}>Xóa lọc</button>
          </div>
        </div>
      </section>

      <section className="home-section">
        <h2>Plan du lịch sinh thái</h2>
        {loading && <LoadingStatus label="Đang tải plan..." />}
        {error && <div className="inline-error">{error}</div>}
        {!loading && !error && visible.length === 0 && (
          <EmptyState title="Chưa có plan công khai" message="Hãy tạo plan đầu tiên và chia sẻ với mọi người." />
        )}
        <div className="plan-grid">
          {visible.map((plan) => <PlanCard key={plan.id} plan={plan} />)}
        </div>
      </section>
    </div>
  );
}
