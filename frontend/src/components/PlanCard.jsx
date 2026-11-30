import { Link } from 'react-router-dom';
import Icon from './Icons';
import { PLAN_TYPE_LABELS, VISIBILITY_LABELS, formatVnd } from '../constants/labels';

export default function PlanCard({ plan }) {
  const stats = plan.interactions ?? {};
  const apiOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');
  const photo = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';
  return (
    <Link to={`/plans/${plan.id}`} className="plan-card">
      <div className="plan-card-cover">
        {photo && <img src={photo} alt="" onError={(e) => { e.currentTarget.style.display = 'none'; }} />}
        <span className="plan-tag">{PLAN_TYPE_LABELS[plan.type] || plan.type || 'Du lịch'}</span>
        {!photo && <span className="plan-photo-text">ẢNH</span>}
      </div>
      <div className="plan-card-body">
        <h4>{plan.title}</h4>
        <p className="plan-card-sub">{plan.destination || plan.destination_name}</p>
        <div className="plan-card-stats">
          <span><Icon name="heart" size={15} /> {stats.likes ?? 0}</span>
          <span><Icon name="eye" size={15} /> {stats.saves ?? 0}</span>
          <span><Icon name="wallet" size={15} /> {formatVnd(plan.estimated_total_cost ?? 0)}</span>
        </div>
        <span className="plan-card-visibility">
          {plan.visibility === 'public' ? <Icon name="globe" size={14} /> : <Icon name="lock" size={14} />}
          {VISIBILITY_LABELS[plan.visibility] || 'Riêng tư'}
        </span>
      </div>
    </Link>
  );
}
