import { Link } from 'react-router-dom';
import Icon from './Icons';
import { PLAN_TYPE_LABELS, formatVnd } from '../constants/labels';
import { getPlanDurationDays } from '../pages/homeUtils';

export default function PlanCard({ plan, showStats = true, interactive = true, budgetMode = 'default' }) {
  const stats = plan.interactions ?? {};
  const apiOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');
  const photo = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';
  const durationDays = getPlanDurationDays(plan);
  const memberCount = Number(plan.active_member_count);
  const hasMemberCount = Number.isInteger(memberCount) && memberCount >= 0;
  const perPersonBudget = Number(plan.est_cost_per_person_day);
  const hasPerPersonBudget = plan.est_cost_per_person_day !== null
    && plan.est_cost_per_person_day !== undefined
    && Number.isFinite(perPersonBudget)
    && perPersonBudget >= 0;
  const totalBudget = Number(plan.estimated_total_cost);
  const hasTotalBudget = plan.estimated_total_cost !== null
    && plan.estimated_total_cost !== undefined
    && Number.isFinite(totalBudget)
    && totalBudget > 0;
  const estimatedGroupTotal = totalBudget * (hasMemberCount ? Math.max(1, memberCount) : 1);
  const showEstimatedTotal = budgetMode === 'estimated';
  const budget = showEstimatedTotal
    ? estimatedGroupTotal
    : (hasPerPersonBudget ? perPersonBudget : totalBudget);
  const budgetLabel = showEstimatedTotal
    ? 'Tổng dự tính'
    : (hasPerPersonBudget ? 'Ngân sách/người/ngày' : 'Tổng dự toán');
  const hasBudget = showEstimatedTotal ? hasTotalBudget : (hasPerPersonBudget || hasTotalBudget);

  const interactionStats = [
    { key: 'likes', icon: 'heart', label: 'lượt thích' },
    { key: 'comments', icon: 'comment', label: 'bình luận' },
    { key: 'shares', icon: 'share', label: 'lượt chia sẻ' },
    { key: 'saves', icon: 'bookmark', label: 'lượt lưu' },
  ];

  const cardBody = (
    <>
      <div className="plan-card-cover">
        {photo && <img src={photo} alt="" onError={(e) => { e.currentTarget.style.display = 'none'; }} />}
        <div className="plan-card-badges">
          <span className="plan-tag">{PLAN_TYPE_LABELS[plan.type] || plan.type || 'Du lịch'}</span>
          {plan.plan_tier === 'premium' && <span className="plan-premium-badge"><Icon name="premium" size={12} /> Premium</span>}
        </div>
        {!photo && <span className="plan-card-placeholder"><Icon name="image" size={28} /><span>Chuyến đi đang chờ bạn</span></span>}
      </div>
      <div className="plan-card-body">
        <h3>{plan.title}</h3>
        <p className="plan-card-sub"><Icon name="pin" size={14} /><span>{plan.destination || plan.destination_name || 'Đang cập nhật điểm đến'}{hasMemberCount ? ` · ${memberCount} người đi` : ''}</span></p>
        <div className="plan-card-details">
          <span className="plan-card-duration">
            <Icon name="calendar" size={14} />
            {durationDays ? `${durationDays} ngày${durationDays > 1 ? ` ${durationDays - 1} đêm` : ''}` : 'Thời gian linh hoạt'}
          </span>
          <span className="plan-card-budget">
            <small>{budgetLabel}</small>
            <strong>{hasBudget ? formatVnd(budget) : 'Chưa cập nhật'}</strong>
          </span>
        </div>
        {showStats && (
          <div className="plan-card-stats" role="group" aria-label="Số lượt tương tác">
            {interactionStats.map(({ key, icon, label }) => {
              const count = Number(stats[key] ?? 0);
              return (
                <span key={key} className={`plan-stat plan-stat-${key}`} title={`${count.toLocaleString('vi-VN')} ${label}`}>
                  <Icon name={icon} size={15} />
                  <span>{count.toLocaleString('vi-VN')}</span>
                </span>
              );
            })}
          </div>
        )}
      </div>
    </>
  );

  if (!interactive) {
    return <div className="plan-card is-preview">{cardBody}</div>;
  }

  return <Link to={`/plans/${plan.id}`} className="plan-card">{cardBody}</Link>;
}
