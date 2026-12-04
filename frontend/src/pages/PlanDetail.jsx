import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import Icon from '../components/Icons';
import { Modal, LoadingStatus, EmptyState } from '../components';
import { planService } from '../services/planService';
import { locationService } from '../services/locationService';
import { useAuth } from '../contexts/AuthContext';
import { CATEGORIES, TRAVEL_MODES } from '../constants/enums';
import {
  CATEGORY_LABELS, TRAVEL_MODE_LABELS, PLAN_TYPE_LABELS,
  VISIBILITY_LABELS, formatVnd,
} from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { locationImageUrl } from './locationUtils';

export default function PlanDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { isAuthenticated } = useAuth();
  const [plan, setPlan] = useState(null);
  const [cost, setCost] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busyAction, setBusyAction] = useState('');
  const [pickerRoute, setPickerRoute] = useState(null);
  const [editingItem, setEditingItem] = useState(null);
  const [editingRoute, setEditingRoute] = useState(null);
  const [editingPlan, setEditingPlan] = useState(false);
  const [deleting, setDeleting] = useState(null);
  const [drag, setDrag] = useState(null);

  const fetchData = useCallback(() => Promise.all([planService.detail(id), planService.cost(id)])
    .then(([p, c]) => { setPlan(p); setCost(c); })
    .catch((err) => setError(err.message))
    .finally(() => setLoading(false)), [id]);
  const load = () => { setLoading(true); return fetchData(); };
  useEffect(() => { fetchData(); }, [fetchData]);

  const run = async (fn) => {
    try { await fn(); setError(''); load(); }
    catch (err) { setError(err.message); }
  };

  const toggleVisibility = () => run(() => planService.setVisibility(id, plan.visibility === 'public' ? 'private' : 'public'));
  const removePlan = () => run(async () => { await planService.remove(id); navigate('/my-plans'); });
  const changePhoto = async (event) => {
    const file = event.target.files?.[0];
    try {
      validatePhoto(file);
      await run(() => planService.uploadPhoto(id, file));
    } catch (err) {
      setError(err.message);
    } finally {
      event.target.value = '';
    }
  };

  const requireLogin = () => navigate('/login', { state: { from: { pathname: location.pathname } } });
  const toggleSocial = async (kind) => {
    if (!isAuthenticated) return requireLogin();
    const stateKey = kind === 'like' ? 'liked' : 'saved';
    const enabled = !plan.interaction_state?.[stateKey];
    setBusyAction(kind);
    try {
      const request = kind === 'like'
        ? (enabled ? planService.like : planService.unlike)
        : (enabled ? planService.save : planService.unsave);
      const result = await request(id);
      setPlan((current) => ({
        ...current,
        interactions: result.interactions,
        interaction_state: { ...current.interaction_state, [stateKey]: result[stateKey] },
      }));
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyAction('');
    }
  };
  const sharePlan = async () => {
    setBusyAction('share');
    try {
      const url = window.location.href;
      if (navigator.share) {
        await navigator.share({ title: plan.title, text: plan.description || '', url });
      } else {
        await navigator.clipboard.writeText(url);
      }
      const result = await planService.share(id);
      setPlan((current) => ({
        ...current,
        interactions: { ...current.interactions, shares: result.shares },
      }));
      setNotice(navigator.share ? 'Đã chia sẻ plan.' : 'Đã sao chép liên kết plan.');
      setError('');
    } catch (err) {
      if (err.name !== 'AbortError') setError(err.message || 'Không thể chia sẻ plan.');
    } finally {
      setBusyAction('');
    }
  };
  const copyPlan = async () => {
    if (!isAuthenticated) return requireLogin();
    setBusyAction('copy');
    try {
      const result = await planService.copy(id);
      navigate(`/plans/${result.plan_id}`);
    } catch (err) {
      setError(err.message);
      setBusyAction('');
    }
  };
  const updateCommentCount = (delta) => setPlan((current) => ({
    ...current,
    interactions: { ...current.interactions, comments: Math.max(0, current.interactions.comments + delta) },
  }));

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải plan..." /></div>;
  if (error && !plan) return <div className="page-shell"><div className="inline-error">{error}</div></div>;
  if (!plan) return null;

  const apiOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');
  const photoSrc = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';
  const ownerName = plan.owner?.name || plan.owner?.username || 'Người tạo plan';
  const ownerAvatar = plan.owner?.avatar_url
    ? (plan.owner.avatar_url.startsWith('/') ? apiOrigin + plan.owner.avatar_url : plan.owner.avatar_url)
    : '';
  const routeDays = new Set(plan.routes.map((route) => route.day_number).filter(Boolean)).size || plan.routes.length;
  const stopCount = plan.routes.reduce((total, route) => total + route.items.length, 0);
  const categoryTotals = (cost?.items ?? []).reduce((totals, item) => {
    totals[item.category] = (totals[item.category] || 0) + Number(item.estimated_cost || 0);
    return totals;
  }, {});

  return (
    <div className="page-shell detail-page plan-view">
      <button type="button" className="back-link" onClick={() => navigate(-1)}>
        <Icon name="back" size={18} /> Quay lại
      </button>
      {error && <div className="inline-error">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}

      <section className="plan-hero">
        <div className="plan-cover">
          {photoSrc
            ? <img src={photoSrc} alt={`Ảnh bìa plan ${plan.title}`} onError={(e) => { e.currentTarget.style.display = 'none'; }} />
            : <div className="plan-cover-fallback"><Icon name="compass" size={38} /><span>{plan.destination || plan.destination_name || 'Cùng Đi'}</span></div>}
          {plan.can_edit && (
            <label className="plan-cover-edit">
              <Icon name="image" size={16} /> Đổi ảnh bìa
              <input type="file" accept={PHOTO_ACCEPT} onChange={changePhoto} aria-label="Đổi ảnh bìa plan" />
            </label>
          )}
        </div>

        <div className="plan-hero-content">
          <div className="badge-row">
            <span className="badge">{PLAN_TYPE_LABELS[plan.type] || plan.type}</span>
            <span className="badge badge-teal"><Icon name="pin" size={14} /> {plan.destination || plan.destination_name || 'Chưa chọn điểm đến'}</span>
            <span className={`badge ${plan.visibility === 'public' ? 'badge-public' : ''}`}>
              <Icon name={plan.visibility === 'public' ? 'globe' : 'lock'} size={14} />
              {VISIBILITY_LABELS[plan.visibility]}
            </span>
          </div>
          <h1>{plan.title}</h1>
          <p className="plan-description">{plan.description || 'Chưa có mô tả cho plan này.'}</p>
          <div className="plan-owner">
            {ownerAvatar
              ? <img src={ownerAvatar} alt="" />
              : <span className="plan-owner-fallback" aria-hidden="true">{ownerName.slice(0, 1).toUpperCase()}</span>}
            <span>Tạo bởi <strong>{ownerName}</strong></span>
            <span className="plan-date"><Icon name="calendar" size={15} /> {plan.start_date || 'Chưa chọn ngày'}{plan.end_date ? ` – ${plan.end_date}` : ''}</span>
          </div>

          {plan.visibility === 'public' && (
            <div className="plan-engagement" aria-label="Tương tác với plan">
              <button type="button" className={`btn btn-engagement ${plan.interaction_state?.liked ? 'is-selected' : ''}`} onClick={() => toggleSocial('like')} disabled={busyAction === 'like'} aria-pressed={!!plan.interaction_state?.liked}>
                <Icon name="heart" size={17} /> Thích <strong>{plan.interactions.likes}</strong>
              </button>
              <button type="button" className={`btn btn-engagement ${plan.interaction_state?.saved ? 'is-selected' : ''}`} onClick={() => toggleSocial('save')} disabled={busyAction === 'save'} aria-pressed={!!plan.interaction_state?.saved}>
                <Icon name="bookmark" size={17} /> Lưu <strong>{plan.interactions.saves}</strong>
              </button>
              <button type="button" className="btn btn-engagement" onClick={sharePlan} disabled={busyAction === 'share'}>
                <Icon name="share" size={17} /> Chia sẻ <strong>{plan.interactions.shares}</strong>
              </button>
              <button type="button" className="btn btn-primary plan-copy-button" onClick={copyPlan} disabled={busyAction === 'copy'}>
                {busyAction === 'copy' ? 'Đang sao chép...' : 'Sao chép plan này'}
              </button>
            </div>
          )}

          {plan.can_edit && (
            <div className="detail-actions plan-owner-actions">
              <button type="button" className="btn btn-sm btn-ghost" onClick={() => setEditingPlan(true)}><Icon name="edit" size={16} /> Sửa plan</button>
              <button type="button" className="btn btn-sm btn-ghost" onClick={toggleVisibility}>
                <Icon name={plan.visibility === 'public' ? 'lock' : 'globe'} size={16} />
                Chuyển {plan.visibility === 'public' ? 'riêng tư' : 'công khai'}
              </button>
              <button type="button" className="btn btn-sm btn-danger-ghost" onClick={() => setDeleting({ type: 'plan' })}><Icon name="trash" size={16} /> Xóa</button>
            </div>
          )}
        </div>
      </section>

      <section className="plan-overview" aria-label="Thông tin tóm tắt">
        <article><span>Điểm đến</span><strong>{plan.destination || plan.destination_name || 'Chưa cập nhật'}</strong></article>
        <article><span>Loại hình</span><strong>{PLAN_TYPE_LABELS[plan.type] || plan.type}</strong></article>
        <article><span>Thời lượng</span><strong>{routeDays} ngày</strong></article>
        <article><span>Địa điểm</span><strong>{stopCount} điểm dừng</strong></article>
        <article><span>Dự tính mỗi người</span><strong>{formatVnd(cost?.estimated_total_cost ?? plan.estimated_total_cost ?? 0)}</strong></article>
      </section>

      <section className="detail-section">
        <div className="plan-section-heading">
          <div><span className="section-eyebrow">LỊCH TRÌNH</span><h2>Khám phá từng ngày</h2></div>
          {plan.can_edit && <p className="page-hint">Kéo thả hoặc dùng nút mũi tên để sắp xếp.</p>}
        </div>
        <div className="route-grid">
          {plan.routes.map((route) => (
            <article key={route.id} className="route-card">
              <div className="route-head">
                <div className="route-day-heading"><span>NGÀY {route.day_number || route.order_index}</span><strong>{route.name}</strong></div>
                {plan.can_edit && (
                  <span className="route-tools">
                    <button type="button" className="icon-button" aria-label="Sửa route" onClick={() => setEditingRoute(route)}><Icon name="edit" size={16} /></button>
                    <button type="button" className="icon-button" aria-label="Xóa route" onClick={() => setDeleting({ type: 'route', id: route.id })}><Icon name="trash" size={16} /></button>
                  </span>
                )}
              </div>
              <div className="route-items">
                {route.items.length === 0 && <p className="route-empty">Chưa có địa điểm</p>}
                {route.items.map((item, index) => (
                  <div
                    key={item.id}
                    className={`route-item ${drag?.id === item.id ? 'is-dragging' : ''}`}
                    draggable={plan.can_edit}
                    onDragStart={() => setDrag({ id: item.id, routeId: route.id })}
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={() => {
                      if (!plan.can_edit || !drag || drag.routeId !== route.id) return;
                      const ids = route.items.map((i) => i.id).filter((iid) => iid !== drag.id);
                      ids.splice(index, 0, drag.id);
                      run(() => planService.reorder(route.id, ids));
                      setDrag(null);
                    }}
                  >
                    <span className="route-thumb" aria-hidden="true">{CATEGORY_LABELS[item.category]?.slice(0, 1) || 'Đ'}</span>
                    <div className="route-item-info">
                      <strong>{item.location_name}</strong>
                      <small><Icon name="pin" size={12} /> {CATEGORY_LABELS[item.category] || item.category} · {formatVnd(item.estimated_cost)} / người</small>
                    </div>
                    {plan.can_edit && (
                      <span className="item-tools">
                        {index > 0 && <button type="button" className="icon-button" aria-label="Di lên" onClick={() => {
                          const ids = route.items.map((i) => i.id);
                          [ids[index - 1], ids[index]] = [ids[index], ids[index - 1]];
                          run(() => planService.reorder(route.id, ids));
                        }}><Icon name="up" size={15} /></button>}
                        {index < route.items.length - 1 && <button type="button" className="icon-button" aria-label="Di xuống" onClick={() => {
                          const ids = route.items.map((i) => i.id);
                          [ids[index + 1], ids[index]] = [ids[index], ids[index + 1]];
                          run(() => planService.reorder(route.id, ids));
                        }}><Icon name="down" size={15} /></button>}
                        <button type="button" className="icon-button" aria-label="Sửa địa điểm" onClick={() => setEditingItem(item)}><Icon name="edit" size={15} /></button>
                        <button type="button" className="icon-button" aria-label="Xóa địa điểm" onClick={() => setDeleting({ type: 'item', id: item.id })}><Icon name="trash" size={15} /></button>
                      </span>
                    )}
                  </div>
                ))}
              </div>
              {plan.can_edit && (
                <button type="button" className="route-add" onClick={() => setPickerRoute(route)}>
                  <Icon name="plus" size={16} /> Thêm địa điểm
                </button>
              )}
            </article>
          ))}
          {plan.can_edit && (
            <button type="button" className="route-add-card" onClick={() => run(() => planService.addRoute(id, {}))}>
              <Icon name="plus" size={20} /> Thêm route
            </button>
          )}
        </div>
        {plan.routes.length === 0 && <EmptyState title="Chưa có route" message="Thêm route để bắt đầu lịch trình." />}
      </section>

      <section className="detail-section">
        <div className="plan-section-heading">
          <div><span className="section-eyebrow">NGÂN SÁCH</span><h2>Chi phí dự tính</h2></div>
          <p className="page-hint">Mức dự tính tính theo đầu người.</p>
        </div>
        <div className="cost-table-wrap">
          <table className="cost-table">
            <thead><tr><th>STT</th><th>Địa điểm</th><th>Mục</th><th>Dự tính / người</th>{plan.can_view_actual_cost && <th>Thực tế cả nhóm</th>}</tr></thead>
            <tbody>
              {(cost?.items ?? []).map((item, index) => (
                <tr key={item.id}>
                  <td>{index + 1}</td>
                  <td>{item.location_name}</td>
                  <td>{CATEGORY_LABELS[item.category] || item.category}</td>
                  <td><strong>{formatVnd(item.estimated_cost ?? 0)}</strong></td>
                  {plan.can_view_actual_cost && <td>{item.actual_cost === null ? 'Chưa cập nhật' : formatVnd(item.actual_cost ?? 0)}</td>}
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr><td colSpan={plan.can_view_actual_cost ? 3 : 3}>Tổng dự tính mỗi người</td><td><strong>{formatVnd(cost?.estimated_total_cost ?? 0)}</strong></td>{plan.can_view_actual_cost && <td>{cost?.actual_total_cost_group === null ? 'Chưa cập nhật' : formatVnd(cost?.actual_total_cost_group ?? 0)}</td>}</tr>
            </tfoot>
          </table>
        </div>
        <div className="cost-category-summary">
          {CATEGORIES.filter((category) => categoryTotals[category] > 0).map((category) => (
            <article key={category}><span>{CATEGORY_LABELS[category]}</span><strong>{formatVnd(categoryTotals[category])}</strong></article>
          ))}
        </div>
        {!plan.can_view_actual_cost && <p className="plan-cost-note">Chi phí thực tế chỉ hiển thị cho trưởng nhóm và thành viên của plan Premium.</p>}
      </section>

      {plan.visibility === 'public'
        ? <PlanComments planId={id} isAuthenticated={isAuthenticated} currentPath={location.pathname} count={plan.interactions.comments} onCountChange={updateCommentCount} />
        : <section className="plan-private-note"><Icon name="lock" size={18} /> Tương tác cộng đồng và bình luận được ẩn khi plan ở chế độ riêng tư.</section>}

      {pickerRoute && (
        <LocationPicker
          route={pickerRoute}
          onClose={() => setPickerRoute(null)}
          onAdded={() => { setPickerRoute(null); load(); }}
        />
      )}
      {editingItem && (
        <ItemEditor item={editingItem} onClose={() => setEditingItem(null)} onSaved={() => { setEditingItem(null); load(); }} setError={setError} />
      )}
      {editingRoute && (
        <RouteEditor route={editingRoute} onClose={() => setEditingRoute(null)} onSaved={() => { setEditingRoute(null); load(); }} setError={setError} />
      )}
      {editingPlan && (
        <PlanEditor plan={plan} onClose={() => setEditingPlan(false)} onSaved={() => { setEditingPlan(false); load(); }} setError={setError} />
      )}
      {deleting && (
        <Modal title="Xác nhận xóa" onClose={() => setDeleting(null)}>
          <p>Bạn có chắc muốn xóa {deleting.type === 'plan' ? 'plan này' : deleting.type === 'route' ? 'route này' : 'địa điểm này'}?</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setDeleting(null)}>Hủy</button>
            <button type="button" className="btn btn-danger" onClick={() => run(async () => {
              if (deleting.type === 'plan') return removePlan();
              if (deleting.type === 'route') await planService.removeRoute(deleting.id);
              else await planService.removeItem(deleting.id);
              setDeleting(null);
            })}>Xóa</button>
          </div>
        </Modal>
      )}
    </div>
  );
}

function PlanComments({ planId, isAuthenticated, currentPath, count, onCountChange }) {
  const [page, setPage] = useState(1);
  const [data, setData] = useState({ comments: [], pagination: { pages: 0, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [content, setContent] = useState('');
  const [replyingTo, setReplyingTo] = useState(null);
  const [replyContent, setReplyContent] = useState('');
  const [reporting, setReporting] = useState(null);
  const [reportReason, setReportReason] = useState('spam');
  const [reportDescription, setReportDescription] = useState('');

  const load = useCallback(async (targetPage = page) => {
    try {
      const result = await planService.comments(planId, targetPage);
      if (targetPage > 1 && targetPage > result.pagination.pages) {
        setData(result);
        setPage(Math.max(1, result.pagination.pages));
        return;
      }
      setData(result);
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, planId]);

  useEffect(() => {
    let active = true;
    const fetchComments = async () => {
      try {
        const result = await planService.comments(planId, page);
        if (!active) return;
        if (page > 1 && page > result.pagination.pages) {
          setData(result);
          setPage(Math.max(1, result.pagination.pages));
          return;
        }
        setData(result);
        setError('');
      } catch (err) {
        if (active) setError(err.message);
      } finally {
        if (active) setLoading(false);
      }
    };
    fetchComments();
    return () => { active = false; };
  }, [page, planId]);

  const submitComment = async (event, parentId = null) => {
    event.preventDefault();
    const text = parentId === null ? content.trim() : replyContent.trim();
    if (!text || text.length > 2000) return;
    setBusy(true);
    try {
      await planService.createComment(planId, { content: text, parent_comment_id: parentId });
      setContent('');
      setReplyContent('');
      setReplyingTo(null);
      setNotice('Bình luận đã được đăng.');
      onCountChange(1);
      setPage(1);
      setLoading(true);
      await load(1);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const deleteComment = async (comment) => {
    if (!window.confirm('Bạn muốn xóa bình luận này?')) return;
    setBusy(true);
    try {
      await planService.deleteComment(comment.id);
      setNotice('Đã xóa bình luận.');
      onCountChange(-1);
      setLoading(true);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const submitReport = async (event) => {
    event.preventDefault();
    setBusy(true);
    try {
      await planService.reportComment(reporting.id, { reason: reportReason, description: reportDescription.trim() });
      setNotice('Báo cáo đã được gửi để kiểm duyệt.');
      setReporting(null);
      setReportDescription('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const pageCount = data.pagination.pages || 1;
  return (
    <section className="detail-section plan-comments">
      <div className="plan-section-heading">
        <div><span className="section-eyebrow">CỘNG ĐỒNG</span><h2>Bình luận ({count})</h2></div>
        <span className="page-hint">Mỗi trang hiển thị tối đa 10 bình luận</span>
      </div>

      {notice && <div className="inline-success" role="status">{notice}</div>}
      {error && <div className="inline-error" role="alert">{error}</div>}
      {isAuthenticated ? (
        <form className="comment-composer" onSubmit={(event) => submitComment(event)}>
          <label htmlFor="plan-comment">Chia sẻ cảm nhận hoặc góp ý về lịch trình</label>
          <textarea id="plan-comment" value={content} maxLength={2000} onChange={(event) => setContent(event.target.value)} placeholder="Viết bình luận của bạn..." />
          <div className="comment-composer-footer">
            <small>{content.length}/2.000</small>
            <button type="submit" className="btn btn-primary" disabled={busy || !content.trim()}>
              <Icon name="comment" size={16} /> {busy ? 'Đang gửi...' : 'Đăng bình luận'}
            </button>
          </div>
        </form>
      ) : (
        <div className="comment-login-prompt">
          <span>Đăng nhập để bình luận hoặc trả lời.</span>
          <Link className="btn btn-primary btn-sm" to="/login" state={{ from: { pathname: currentPath } }}>Đăng nhập</Link>
        </div>
      )}

      {loading ? <LoadingStatus label="Đang tải bình luận..." /> : (
        <>
          {data.comments.length === 0
            ? <EmptyState title="Chưa có bình luận" message="Hãy là người đầu tiên chia sẻ cảm nhận về plan này." />
            : <div className="comment-list">
              {data.comments.map((comment) => (
                <article className="plan-comment" key={comment.id}>
                  <div className="comment-avatar" aria-hidden="true">{comment.author_name.slice(0, 1).toUpperCase()}</div>
                  <div className="comment-content">
                    <div className="comment-author-row">
                      <strong>{comment.author_name}</strong>
                      <time>{comment.created_at?.slice(0, 16).replace('T', ' ')}</time>
                    </div>
                    <p className={comment.is_deleted ? 'comment-deleted' : ''}>{comment.content}</p>
                    {!comment.is_deleted && (
                      <div className="comment-tools">
                        {isAuthenticated && <button type="button" onClick={() => { setReplyingTo(replyingTo === comment.id ? null : comment.id); setReplyContent(''); }}>Trả lời</button>}
                        {isAuthenticated && !comment.is_own && <button type="button" onClick={() => { setReporting(comment); setReportReason('spam'); }}>Báo cáo</button>}
                        {comment.is_own && <button type="button" onClick={() => deleteComment(comment)} disabled={busy}>Xóa</button>}
                      </div>
                    )}
                    {replyingTo === comment.id && isAuthenticated && (
                      <form className="comment-reply-form" onSubmit={(event) => submitComment(event, comment.id)}>
                        <label htmlFor={`reply-${comment.id}`}>Trả lời {comment.author_name}</label>
                        <textarea id={`reply-${comment.id}`} value={replyContent} maxLength={2000} onChange={(event) => setReplyContent(event.target.value)} />
                        <div className="comment-composer-footer">
                          <small>{replyContent.length}/2.000</small>
                          <button type="submit" className="btn btn-primary btn-sm" disabled={busy || !replyContent.trim()}>Gửi trả lời</button>
                        </div>
                      </form>
                    )}
                    {comment.replies.length > 0 && (
                      <div className="comment-replies">
                        {comment.replies.map((reply) => (
                          <div className="plan-comment comment-reply" key={reply.id}>
                            <div className="comment-avatar" aria-hidden="true">{reply.author_name.slice(0, 1).toUpperCase()}</div>
                            <div className="comment-content">
                              <div className="comment-author-row"><strong>{reply.author_name}</strong><time>{reply.created_at?.slice(0, 16).replace('T', ' ')}</time></div>
                              <p>{reply.content}</p>
                              <div className="comment-tools">
                                {!reply.is_own && isAuthenticated && <button type="button" onClick={() => { setReporting(reply); setReportReason('spam'); }}>Báo cáo</button>}
                                {reply.is_own && <button type="button" onClick={() => deleteComment(reply)} disabled={busy}>Xóa</button>}
                              </div>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </article>
              ))}
            </div>}
          {data.pagination.pages > 1 && (
            <nav className="comment-pagination" aria-label="Phân trang bình luận">
              <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setLoading(true); setPage((value) => value - 1); }} disabled={page <= 1}>Trước</button>
              <span>Trang {page} / {pageCount}</span>
              <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setLoading(true); setPage((value) => value + 1); }} disabled={page >= pageCount}>Tiếp</button>
            </nav>
          )}
        </>
      )}

      {reporting && (
        <Modal title="Báo cáo bình luận" onClose={() => setReporting(null)}>
          <form onSubmit={submitReport}>
            <label className="field"><span>Lý do báo cáo</span>
              <select value={reportReason} onChange={(event) => setReportReason(event.target.value)}>
                <option value="spam">Spam</option>
                <option value="offensive">Nội dung xúc phạm</option>
                <option value="inappropriate_photo">Ảnh không phù hợp</option>
                <option value="other">Lý do khác</option>
              </select>
            </label>
            <label className="field"><span>Mô tả thêm (không bắt buộc)</span>
              <textarea rows="3" maxLength={2000} value={reportDescription} onChange={(event) => setReportDescription(event.target.value)} />
            </label>
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setReporting(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Đang gửi...' : 'Gửi báo cáo'}</button>
            </div>
          </form>
        </Modal>
      )}
    </section>
  );
}

function LocationPicker({ route, onClose, onAdded }) {
  const [source, setSource] = useState('public');
  const [query, setQuery] = useState('');
  const [results, setResults] = useState([]);
  const [selected, setSelected] = useState(null);
  const [form, setForm] = useState({
    category: 'an_uong', estimated_cost: 0, is_anchor: false, travel_mode: 'motorbike', note: '',
  });
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const search = async (activeSource = source) => {
    setLoading(true);
    setError('');
    try {
      if (activeSource === 'public') {
        const data = await locationService.directory({ q: query.trim(), page: 1, per_page: 12, sort: 'rating' });
        setResults(data.locations ?? []);
      } else {
        setResults(await locationService.search(query));
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    let active = true;
    locationService.directory({ page: 1, per_page: 12, sort: 'rating' })
      .then((data) => { if (active) setResults(data.locations ?? []); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  const add = async () => {
    if (!selected) return;
    setBusy(true);
    setError('');
    try {
      await planService.addItem(route.id, { location_id: selected.id, ...form });
      onAdded();
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  return (
    <Modal title="Thêm địa điểm" onClose={onClose} wide className="route-location-modal">
      <div className="route-location-subtitle">Vào {route.name}: chọn điểm đến và thiết lập cho lịch trình.</div>
      <div className="route-location-tabs" role="group" aria-label="Nguồn địa điểm">
        <button type="button" aria-pressed={source === 'public'} onClick={() => {
          setSource('public');
          setSelected(null);
          search('public');
        }}>Địa điểm công khai</button>
        <button type="button" aria-pressed={source === 'search'} onClick={() => {
          setSource('search');
          setSelected(null);
          setResults([]);
          setError('');
        }}>Tìm địa điểm mới</button>
      </div>
      <form className="route-location-search" onSubmit={(event) => { event.preventDefault(); search(); }}>
        <Icon name="search" size={17} aria-hidden="true" />
        <input
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder={source === 'public' ? 'Tìm trong danh bạ địa điểm công khai' : 'Tìm địa điểm trên OpenStreetMap'}
          aria-label="Tìm địa điểm"
        />
        <button type="submit" className="btn btn-primary btn-sm" disabled={loading}>
          {loading ? 'Đang tìm...' : 'Tìm kiếm'}
        </button>
      </form>
      {error && <div className="inline-error" role="alert">{error}</div>}
      <div className="route-location-layout">
        <section className="route-location-results" aria-label="Kết quả địa điểm">
          <div className="route-location-result-heading">
            <strong>{source === 'public' ? 'Địa điểm đã được duyệt' : 'Kết quả tìm kiếm'}</strong>
            <span>{results.length} địa điểm</span>
          </div>
          {loading ? <LoadingStatus label="Đang tải địa điểm..." /> : results.length === 0 ? (
            <EmptyState
              title={source === 'public' ? 'Chưa có địa điểm công khai phù hợp' : 'Chưa có kết quả'}
              message={source === 'public' ? 'Thử từ khóa khác hoặc chuyển sang tìm địa điểm mới.' : 'Nhập tên địa điểm hoặc khu vực rồi tìm kiếm.'}
            />
          ) : (
            <div className="route-location-cards">
              {results.map((place) => {
                const photo = locationImageUrl(place.cover_photo_url);
                return (
                  <button
                    key={place.id || place.provider_place_id}
                    type="button"
                    className={`route-location-card ${selected?.id === place.id ? 'is-selected' : ''}`}
                    aria-pressed={selected?.id === place.id}
                    onClick={() => setSelected(place)}
                  >
                    <span className="route-location-card-cover">
                      {photo ? <img src={photo} alt="" loading="lazy" /> : <Icon name="pin" size={25} aria-hidden="true" />}
                    </span>
                    <span className="route-location-card-copy">
                      <strong>{place.name}</strong>
                      <small>{place.address || 'Chưa có địa chỉ'}</small>
                      {place.rating_count > 0 && <small className="route-location-rating">★ {Number(place.rating_avg).toFixed(1)} · {place.rating_count} đánh giá</small>}
                    </span>
                    {selected?.id === place.id && <span className="route-location-selected">Đã chọn</span>}
                  </button>
                );
              })}
            </div>
          )}
        </section>
        <aside className="route-location-settings" aria-label="Thiết lập địa điểm đã chọn">
          {selected ? (
            <>
              <div className="route-location-selected-head">
                <strong>Thiết lập khi thêm vào route</strong>
                <span>{selected.name}</span>
                <small>{selected.address || 'Chưa có địa chỉ'}</small>
              </div>
              <fieldset className="route-location-choice">
                <legend>Mục trong lịch trình</legend>
                {CATEGORIES.map((category) => (
                  <button key={category} type="button" aria-pressed={form.category === category} className={form.category === category ? 'is-selected' : ''} onClick={() => setForm({ ...form, category })}>
                    {CATEGORY_LABELS[category]}
                  </button>
                ))}
              </fieldset>
              <label className="field"><span>Chi phí dự tính / người (VND)</span>
                <input type="number" min="0" value={form.estimated_cost} onChange={(event) => setForm({ ...form, estimated_cost: Number(event.target.value) })} />
              </label>
              <fieldset className="route-location-choice">
                <legend>Phương tiện từ điểm mốc</legend>
                {TRAVEL_MODES.map((mode) => (
                  <button key={mode} type="button" aria-pressed={form.travel_mode === mode} className={form.travel_mode === mode ? 'is-selected' : ''} onClick={() => setForm({ ...form, travel_mode: mode })}>
                    {TRAVEL_MODE_LABELS[mode]}
                  </button>
                ))}
              </fieldset>
              <label className="field"><span>Ghi chú (tùy chọn)</span>
                <textarea rows="2" value={form.note} onChange={(event) => setForm({ ...form, note: event.target.value })} placeholder="Ví dụ: đặt bàn trước, giờ mở cửa..." />
              </label>
              <label className="check-line"><input type="checkbox" checked={form.is_anchor} onChange={(event) => setForm({ ...form, is_anchor: event.target.checked })} /> Đặt làm điểm mốc</label>
              <div className="modal-actions">
                <button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button>
                <button type="button" className="btn btn-primary" disabled={busy} onClick={add}>{busy ? 'Đang thêm...' : 'Thêm vào route'}</button>
              </div>
            </>
          ) : (
            <div className="route-location-empty-settings">
              <Icon name="pin" size={24} aria-hidden="true" />
              <strong>Chọn một địa điểm</strong>
              <span>Thông tin chi phí, danh mục và ghi chú sẽ hiện tại đây.</span>
            </div>
          )}
        </aside>
      </div>
    </Modal>
  );
}

function ItemEditor({ item, onClose, onSaved, setError }) {
  const [form, setForm] = useState({
    category: item.category, travel_mode: item.travel_mode,
    estimated_cost: item.estimated_cost ?? 0, actual_cost: item.actual_cost ?? '',
    note: item.note || '', is_anchor: !!item.is_anchor,
  });
  const save = async () => {
    try {
      await planService.updateItem(item.id, { ...form, actual_cost: form.actual_cost === '' ? null : Number(form.actual_cost) });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa địa điểm" onClose={onClose}>
      <div className="two-cols">
        <label className="field"><span>Mục</span><select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
          {CATEGORIES.map((c) => <option key={c} value={c}>{CATEGORY_LABELS[c]}</option>)}
        </select></label>
        <label className="field"><span>Phương tiện</span><select value={form.travel_mode} onChange={(e) => setForm({ ...form, travel_mode: e.target.value })}>
          {TRAVEL_MODES.map((m) => <option key={m} value={m}>{TRAVEL_MODE_LABELS[m]}</option>)}
        </select></label>
      </div>
      <label className="field"><span>Chi phí dự tính / người</span><input type="number" min="0" value={form.estimated_cost} onChange={(e) => setForm({ ...form, estimated_cost: Number(e.target.value) })} /></label>
      <label className="field"><span>Chi phí thực tế cả nhóm (Premium)</span><input type="number" min="0" value={form.actual_cost} onChange={(e) => setForm({ ...form, actual_cost: e.target.value })} /></label>
      <label className="field"><span>Ghi chú</span><textarea rows="2" value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} /></label>
      <label className="check-line"><input type="checkbox" checked={form.is_anchor} onChange={(e) => setForm({ ...form, is_anchor: e.target.checked })} /> Đặt làm điểm mốc</label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function RouteEditor({ route, onClose, onSaved, setError }) {
  const [name, setName] = useState(route.name);
  const [day, setDay] = useState(route.day_number ?? 1);
  const save = async () => {
    try { await planService.updateRoute(route.id, { name, day_number: Number(day) }); onSaved(); }
    catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa route" onClose={onClose}>
      <label className="field"><span>Tên route</span><input value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field"><span>Ngày thứ</span><input type="number" min="1" value={day} onChange={(e) => setDay(e.target.value)} /></label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function PlanEditor({ plan, onClose, onSaved, setError }) {
  const [form, setForm] = useState({
    title: plan.title, destination: plan.destination || plan.destination_name || '',
    description: plan.description || '', start_date: plan.start_date || '', end_date: plan.end_date || '',
  });
  const save = async () => {
    try {
      await planService.update(plan.id, { ...form, start_date: form.start_date || null, end_date: form.end_date || null });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa plan" onClose={onClose}>
      <label className="field"><span>Tên plan</span><input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
      <label className="field"><span>Điểm đến</span><input value={form.destination} onChange={(e) => setForm({ ...form, destination: e.target.value })} /></label>
      <label className="field"><span>Mô tả</span><textarea rows="3" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></label>
      <div className="two-cols">
        <label className="field"><span>Ngày bắt đầu</span><input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} /></label>
        <label className="field"><span>Ngày kết thúc</span><input type="date" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} /></label>
      </div>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}
