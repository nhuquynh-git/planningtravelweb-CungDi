import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { newbieMissionService } from '../services/newbieMissionService';
import Icon from './Icons';
import './NewbieMissionWidget.css';

const REFRESH_INTERVAL_MS = 60_000;

export default function NewbieMissionWidget() {
  const { isAuthenticated, user } = useAuth();
  const { pathname } = useLocation();
  const [snapshot, setSnapshot] = useState({ userId: null, summary: null, error: '' });
  const [expanded, setExpanded] = useState(false);
  const [retryKey, setRetryKey] = useState(0);

  useEffect(() => {
    if (!isAuthenticated || !user?.id) return undefined;

    let active = true;
    let refreshing = false;
    const refresh = () => {
      if (refreshing) return;
      refreshing = true;
      newbieMissionService.summary()
        .then((summary) => {
          if (active) setSnapshot({ userId: user.id, summary, error: '' });
        })
        .catch((error) => {
          if (active) {
            setSnapshot((previous) => ({
              userId: user.id,
              summary: previous.userId === user.id ? previous.summary : null,
              error: error.message || 'Không thể tải tiến độ nhiệm vụ.',
            }));
          }
        })
        .finally(() => { refreshing = false; });
    };

    refresh();
    const intervalId = window.setInterval(refresh, REFRESH_INTERVAL_MS);
    window.addEventListener('focus', refresh);

    return () => {
      active = false;
      window.clearInterval(intervalId);
      window.removeEventListener('focus', refresh);
    };
  }, [isAuthenticated, pathname, retryKey, user?.id]);

  if (!isAuthenticated) return null;

  const summary = snapshot.userId === user?.id ? snapshot.summary : null;
  if (summary?.completed) return null;
  const error = snapshot.userId === user?.id ? snapshot.error : '';
  const missions = summary?.missions ?? [];
  const completedCount = missions.filter((mission) => mission.completed).length;
  const total = missions.length;
  const percent = total > 0 ? Math.round((completedCount / total) * 100) : 0;
  const triggerText = summary
    ? (summary.completed ? 'Đã hoàn thành' : `${completedCount}/${total} nhiệm vụ`)
    : (error ? 'Không tải được tiến độ' : 'Đang tải tiến độ...');

  return (
    <aside className="newbie-mission-widget" aria-label="Theo dõi nhiệm vụ tân thủ">
      {expanded && (
        <section id="newbie-widget-panel" className="newbie-widget-panel" aria-label="Tiến độ nhiệm vụ tân thủ">
          <header className="newbie-widget-panel-header">
            <div>
              <span className="newbie-widget-eyebrow">HÀNH TRÌNH ĐẦU TIÊN</span>
              <h2>Nhiệm vụ tân thủ</h2>
            </div>
            <button
              type="button"
              className="newbie-widget-close"
              aria-label="Thu gọn tiến độ nhiệm vụ"
              onClick={() => setExpanded(false)}
            >
              <Icon name="close" size={18} />
            </button>
          </header>

          {summary ? (
            <>
              <div className="newbie-widget-progress-label">
                <strong>{summary.completed ? 'Đã hoàn thành chuỗi nhiệm vụ' : 'Tiến độ của bạn'}</strong>
                <span>{percent}%</span>
              </div>
              <div
                className="newbie-widget-progress-track"
                role="progressbar"
                aria-label="Tiến độ nhiệm vụ tân thủ"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
              >
                <span style={{ width: `${percent}%` }} />
              </div>
              <ul className="newbie-widget-missions">
                {missions.map((mission) => (
                  <li className={mission.completed ? 'is-complete' : ''} key={mission.id}>
                    <span className="newbie-widget-check" aria-hidden="true">
                      {mission.completed ? <Icon name="check" size={13} /> : null}
                    </span>
                    <span className="newbie-widget-mission-title">{mission.title}</span>
                    <span className="newbie-widget-mission-count">{mission.current}/{mission.target}</span>
                  </li>
                ))}
              </ul>
              {error && <p className="newbie-widget-stale-note" role="status">{error}</p>}
            </>
          ) : (
            <div className="newbie-widget-load-state" role={error ? 'alert' : 'status'}>
              <p>{error || 'Đang tải tiến độ nhiệm vụ của bạn...'}</p>
              {error && (
                <button type="button" onClick={() => setRetryKey((value) => value + 1)}>
                  Thử tải lại
                </button>
              )}
            </div>
          )}

          <Link className="newbie-widget-link" to="/newbie-mission" onClick={() => setExpanded(false)}>
            {summary?.completed ? 'Mở chứng nhận và thông tin nhận thưởng' : 'Xem chi tiết nhiệm vụ'}
          </Link>
        </section>
      )}

      <button
        type="button"
        className={`newbie-widget-trigger ${summary?.completed ? 'is-complete' : ''}`}
        aria-expanded={expanded}
        aria-controls={expanded ? 'newbie-widget-panel' : undefined}
        onClick={() => setExpanded((value) => !value)}
      >
        <span className="newbie-widget-trigger-icon"><Icon name="plan" size={18} /></span>
        <span className="newbie-widget-trigger-copy">
          <strong>Nhiệm vụ tân thủ</strong>
          <span aria-live="polite">{triggerText}</span>
        </span>
        {summary && !summary.completed && <span className="newbie-widget-trigger-count">{completedCount}/{total}</span>}
        {summary?.completed && <Icon name="check" size={17} className="newbie-widget-trigger-done" />}
      </button>
    </aside>
  );
}
