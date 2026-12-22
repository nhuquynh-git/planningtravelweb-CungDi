import { Link } from 'react-router-dom';
import Icon from './Icons';
import UserAvatar from './UserAvatar';
import AchievementStars from './AchievementStars';
import { API_ORIGIN } from '../services/apiConfig';
import { PLAN_TYPE_LABELS, formatVnd } from '../constants/labels';
import { getPlanDurationDays } from '../pages/homeUtils';

export default function PlanCard({ plan, showStats = true, interactive = true, budgetMode = 'default' }) {
  const stats = plan.interactions ?? {};
  const apiOrigin = API_ORIGIN;
  const photo = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';
  const durationDays = getPlanDurationDays(plan);
  const memberCount = Number(plan.active_member_count);
  const hasMemberCount = Number.isInteger(memberCount) && memberCount >= 0;
  const totalBudget = Number(plan.estimated_total_cost);
  const hasTotalBudget = plan.estimated_total_cost !== null
    && plan.estimated_total_cost !== undefined
    && Number.isFinite(totalBudget)
    && totalBudget > 0;
  const budget = totalBudget;
  const budgetLabel = budgetMode === 'estimated' ? 'Tổng dự tính' : 'Tổng dự toán';
  const hasBudget = hasTotalBudget;
  const destinations = Array.isArray(plan.destination_cities)
    ? plan.destination_cities.map((city) => `${city.name_vi || city.name}${city.country_code ? `, ${city.country_code}` : ''}`).join(' · ')
    : '';
  const destinationLabel = destinations || plan.destination || plan.destination_name || 'Đang cập nhật điểm đến';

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
        <p className="plan-card-sub"><Icon name="pin" size={14} /><span>{destinationLabel}{hasMemberCount ? ` · ${memberCount} người đi` : ''}</span></p>
        {plan.owner && (
          <div className="plan-card-owner">
            <UserAvatar className="plan-card-owner-avatar" name={plan.owner.name} src={plan.owner.avatar_url} />
            <strong>{plan.owner.name || plan.owner.username || 'Người dùng'}</strong>
            <AchievementStars stars={plan.owner.achievement_stars} />
          </div>
        )}
        <div className="plan-card-details">
          <span className="plan-card-duration">
            <Icon name="calendar" size={14} />
            {durationDays ? `${durationDays} ngày${durationDays > 1 ? ` ${durationDays - 1} đêm` : ''}` : 'Thời gian linh hoạt'}
          </span>
          <span className="plan-card-budget">
            <small>{budgetLabel}</small>
            <strong>{hasBudget ? `${formatVnd(budget)} / người` : 'Chưa cập nhật'}</strong>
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
