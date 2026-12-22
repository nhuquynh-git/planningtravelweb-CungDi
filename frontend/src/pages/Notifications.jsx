import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import AchievementStars from '../components/AchievementStars';
import { EmptyState, LoadingStatus } from '../components';
import { notificationService } from '../services/notificationService';
import { planService } from '../services/planService';
import {
  NOTIFICATION_CATEGORY_LABELS,
  NOTIFICATION_TYPE_ICONS,
  NOTIFICATION_TYPE_LABELS,
  NOTIFICATION_TYPE_TONES,
} from '../constants/labels';
import './Notifications.css';

const TABS = [
  { id: 'all', label: 'Tất cả' },
  { id: 'unread', label: 'Chưa đọc' },
  { id: 'interaction', label: NOTIFICATION_CATEGORY_LABELS.interaction },
  { id: 'member', label: NOTIFICATION_CATEGORY_LABELS.member },
  { id: 'cost', label: NOTIFICATION_CATEGORY_LABELS.cost },
  { id: 'system', label: NOTIFICATION_CATEGORY_LABELS.system },
];

const EMPTY = {
  notifications: [],
  pagination: { page: 1, per_page: 20, total: 0, pages: 0 },
  counts: { all: 0, unread: 0, interaction: 0, member: 0, cost: 0, system: 0 },
};

/** Thời gian tương đối kiểu "5 phút trước". */
function relativeTime(value) {
  if (!value) return '';
  const time = new Date(String(value).replace(' ', 'T') + (String(value).includes('Z') ? '' : 'Z'));
  if (Number.isNaN(time.getTime())) return '';
  const seconds = Math.max(0, Math.floor((Date.now() - time.getTime()) / 1000));
  if (seconds < 60) return 'Vừa xong';
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes} phút trước`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} giờ trước`;
  const days = Math.floor(hours / 24);
  if (days < 7) return `${days} ngày trước`;
  return time.toLocaleDateString('vi-VN');
}

function typeLabel(n) {
  return NOTIFICATION_TYPE_LABELS[n.type] || 'Thông báo';
}

function avatarInitial(n) {
  const name = n.actor?.name || n.actor?.username || '';
  if (name.trim()) return name.trim().charAt(0).toUpperCase();
  return typeLabel(n).trim().charAt(0).toUpperCase();
}

function NotificationText({ notification }) {
  const actorName = notification.actor?.name;
  const text = notification.text || '';
  if (actorName && text.startsWith(actorName)) {
    return (
      <>
        <strong>{actorName}</strong>
        {text.slice(actorName.length)}
      </>
    );
  }
  return text;
}

function NotificationCard({ notification, busy, acted, onMarkRead, onAction }) {
  const tone = NOTIFICATION_TYPE_TONES[notification.type] || 'teal';
  const icon = NOTIFICATION_TYPE_ICONS[notification.type] || 'bell';
  const showAction = !acted && notification.action;
  const actionKey = `${notification.id}:action`;

  return (
    <article
      className={`notif-card ${notification.is_read ? 'is-read' : 'is-unread'}`}
      onClick={() => onMarkRead(notification)}
    >
      <span className={`notif-avatar tone-${tone}`}>
        {notification.actor?.name ? avatarInitial(notification) : <Icon name={icon} size={18} />}
      </span>

      <div className="notif-body">
        <div className="notif-meta">
          <span className={`notif-badge tone-${tone}`}>
            <Icon name={icon} size={12} />
            {typeLabel(notification)}
          </span>
          <span className="notif-time">{relativeTime(notification.created_at)}</span>
        </div>

        <p className="notif-text"><NotificationText notification={notification} /></p>
        {notification.actor && <AchievementStars stars={notification.actor.achievement_stars} />}

        {notification.excerpt && <p className="notif-excerpt">{notification.excerpt}</p>}

        {showAction && (
          <div className="notif-actions" onClick={(event) => event.stopPropagation()}>
            {notification.action === 'join_request' && (
              <>
                <button
                  type="button"
                  className="notif-btn"
                  disabled={busy === `${notification.id}:approve`}
                  onClick={() => onAction(notification, 'approve')}
                >
                  Duyệt
                </button>
                <button
                  type="button"
                  className="notif-btn ghost"
                  disabled={busy === `${notification.id}:reject`}
                  onClick={() => onAction(notification, 'reject')}
                >
                  Từ chối
                </button>
              </>
            )}
            {notification.action === 'open_plan' && (
              <button
                type="button"
                className="notif-btn"
                disabled={busy === actionKey}
                onClick={() => onAction(notification, 'open_plan')}
              >
                Mở plan
              </button>
            )}
            {notification.action === 'view_cost' && (
              <button
                type="button"
                className="notif-btn"
                disabled={busy === actionKey}
                onClick={() => onAction(notification, 'view_cost')}
              >
                Xem chi phí
              </button>
            )}
            {notification.action === 'unsave' && (
              <button
                type="button"
                className="notif-btn"
                disabled={busy === `${notification.id}:unsave`}
                onClick={() => onAction(notification, 'unsave')}
              >
                Bỏ lưu
              </button>
            )}
            {notification.action === 'open_premium' && (
              <button
                type="button"
                className="notif-btn"
                disabled={busy === actionKey}
                onClick={() => onAction(notification, 'open_premium')}
              >
                Xem Premium
              </button>
            )}
            {notification.action === 'open_moderation' && (
              <button
                type="button"
                className="notif-btn"
                disabled={busy === actionKey}
                onClick={() => onAction(notification, 'open_moderation')}
              >
                Mở kiểm duyệt
              </button>
            )}
          </div>
        )}
      </div>

      {!notification.is_read && <span className="notif-dot" aria-label="Chưa đọc" />}
    </article>
  );
}

export default function Notifications() {
  const navigate = useNavigate();
  const [filter, setFilter] = useState('all');
  const [data, setData] = useState(EMPTY);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState('');
  const [acted, setActed] = useState(() => new Set());

  const load = useCallback(async ({ nextPage = 1, append = false, silent = false } = {}) => {
    if (!silent) setLoading(true);
    setError('');
    try {
      const result = await notificationService.list({ filter, page: nextPage, per_page: 20 });
      setData((prev) => ({
        ...result,
        notifications: append
          ? [...prev.notifications, ...result.notifications]
          : result.notifications,
      }));
    } catch (err) {
      setError(err.message);
    } finally {
      if (!silent) setLoading(false);
    }
  }, [filter]);

  useEffect(() => { load({ nextPage: 1 }); }, [load]);

  const markRead = async (notification) => {
    if (notification.is_read) return;
    setData((prev) => ({
      ...prev,
      notifications: prev.notifications.map((item) => (
        item.id === notification.id ? { ...item, is_read: true } : item
      )),
      counts: { ...prev.counts, unread: Math.max(0, prev.counts.unread - 1) },
    }));
    try {
      await notificationService.markRead(notification.id);
      window.dispatchEvent(new Event('notifications:changed'));
    } catch {
      /* Đánh dấu đọc lỗi không nên chặn thao tác chính. */
    }
  };

  const handleAction = async (notification, action) => {
    setBusy(`${notification.id}:${action}`);
    setError('');
    setNotice('');
    try {
      if (action === 'approve') {
        await planService.approveMember(notification.plan_id, notification.member_id);
        setNotice('Đã duyệt yêu cầu tham gia plan.');
      } else if (action === 'reject') {
        await planService.rejectMember(notification.plan_id, notification.member_id);
        setNotice('Đã từ chối yêu cầu tham gia plan.');
      } else if (action === 'unsave') {
        await planService.unsave(notification.plan_id);
        setNotice('Đã bỏ lưu plan.');
      } else if (action === 'open_plan') {
        await markRead(notification);
        navigate(`/plans/${notification.plan_id}`);
        return;
      } else if (action === 'view_cost') {
        await markRead(notification);
        navigate(`/plans/${notification.plan_id}`, { state: { budgetTab: 'actual' } });
        return;
      } else if (action === 'open_premium') {
        await markRead(notification);
        navigate(notification.data?.order_review
          ? `/admin/credit-orders/${notification.data.order_id}`
          : '/premium');
        return;
      } else if (action === 'open_moderation') {
        await markRead(notification);
        navigate(notification.data?.moderation_path || '/admin/locations');
        return;
      }

      setActed((prev) => new Set(prev).add(notification.id));
      await markRead(notification);
      await load({ silent: true });
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const markAllRead = async () => {
    setBusy('all');
    setError('');
    try {
      await notificationService.markAllRead();
      setData((prev) => ({
        ...prev,
        notifications: prev.notifications.map((item) => ({ ...item, is_read: true })),
        counts: { ...prev.counts, unread: 0 },
      }));
      window.dispatchEvent(new Event('notifications:changed'));
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const counts = data.counts || EMPTY.counts;
  const unreadItems = data.notifications.filter((item) => !item.is_read);
  const readItems = data.notifications.filter((item) => item.is_read);
  const hasMore = data.pagination.page < data.pagination.pages;

  return (
    <div className="page-shell notifications-page">
      <div className="notif-head">
        <div>
          <h1>Thông báo</h1>
          <p className="notif-subtitle">Cập nhật mới về các plan bạn tạo, tham gia và lưu.</p>
        </div>
        <button
          type="button"
          className="notif-mark-all"
          onClick={markAllRead}
          disabled={busy === 'all' || counts.unread === 0}
        >
          Đánh dấu tất cả đã đọc
        </button>
      </div>

      <div className="notif-tabs" role="tablist" aria-label="Lọc thông báo">
        {TABS.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            aria-selected={filter === tab.id}
            className={`notif-tab ${filter === tab.id ? 'is-active' : ''}`}
            onClick={() => setFilter(tab.id)}
          >
            {tab.label}
            {(tab.id === 'all' || tab.id === 'unread') && counts[tab.id] > 0 && (
              <span className="notif-tab-count">{counts[tab.id]}</span>
            )}
          </button>
        ))}
      </div>

      {error && <div className="inline-error">{error}</div>}
      {notice && <div className="notif-notice">{notice}</div>}

      {loading ? (
        <LoadingStatus label="Đang tải thông báo..." />
      ) : data.notifications.length === 0 ? (
        <EmptyState
          title="Chưa có thông báo"
          message={filter === 'unread' ? 'Bạn đã đọc hết thông báo.' : 'Bạn chưa có thông báo nào.'}
        />
      ) : (
        <>
          {unreadItems.length > 0 && (
            <section className="notif-group">
              <h2 className="notif-group-title">Mới</h2>
              <div className="notif-list">
                {unreadItems.map((item) => (
                  <NotificationCard
                    key={item.id}
                    notification={item}
                    busy={busy}
                    acted={acted.has(item.id)}
                    onMarkRead={markRead}
                    onAction={handleAction}
                  />
                ))}
              </div>
            </section>
          )}

          {readItems.length > 0 && (
            <section className="notif-group">
              <h2 className="notif-group-title">Trước đó</h2>
              <div className="notif-list">
                {readItems.map((item) => (
                  <NotificationCard
                    key={item.id}
                    notification={item}
                    busy={busy}
                    acted={acted.has(item.id)}
                    onMarkRead={markRead}
                    onAction={handleAction}
                  />
                ))}
              </div>
            </section>
          )}

          {hasMore && (
            <button
              type="button"
              className="notif-more"
              onClick={() => load({ nextPage: data.pagination.page + 1, append: true })}
            >
              Xem thêm
            </button>
          )}
        </>
      )}
    </div>
  );
}
