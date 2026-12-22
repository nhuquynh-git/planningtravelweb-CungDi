import { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import Icon from '../components/Icons';
import AchievementStars from '../components/AchievementStars';
import { EmptyState, LoadingStatus, Modal, PlanCard, Pagination } from '../components';
import { planService } from '../services/planService';
import { PLAN_MEMBER_STATUS_LABELS, VISIBILITY_LABELS } from '../constants/labels';
import './MyPlans.css';

const EMPTY_PLANS = { created: [], joined: [], pending: [], saved: [] };
const TABS = [
  { id: 'created', label: 'Đã tạo' },
  { id: 'joined', label: 'Tham gia' },
  { id: 'saved', label: 'Đã lưu' },
];

export default function MyPlans() {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const initialInvite = (searchParams.get('invite') || '').trim().toUpperCase();
  const [plans, setPlans] = useState(EMPTY_PLANS);
  const [activeTab, setActiveTab] = useState(initialInvite ? 'joined' : 'created');
  const [tabPages, setTabPages] = useState({ created: 1, joined: 1, saved: 1 });
  const [pagination, setPagination] = useState({});
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [toDelete, setToDelete] = useState(null);
  const [toLeave, setToLeave] = useState(null);
  const [toCancel, setToCancel] = useState(null);
  const [toReject, setToReject] = useState(null);
  const [busyAction, setBusyAction] = useState(initialInvite ? 'preview' : '');
  const [inviteOpen, setInviteOpen] = useState(Boolean(initialInvite));
  const [inviteCode, setInviteCode] = useState(initialInvite);
  const [invitePreview, setInvitePreview] = useState(null);
  const [inviteError, setInviteError] = useState('');

  const load = async (tab = activeTab, page = tabPages[tab]) => {
    setLoading(true);
    setError('');
    try {
      const result = await planService.mine({ tab, page, per_page: 12 });
      setPlans({ ...EMPTY_PLANS, ...result });
      setPagination(result.pagination || {});
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    let active = true;
    planService.mine({ tab: activeTab, page: tabPages[activeTab], per_page: 12 })
      .then((result) => { if (active) { setPlans({ ...EMPTY_PLANS, ...result }); setPagination(result.pagination || {}); } })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [activeTab, tabPages]);

  useEffect(() => {
    const inviteParam = (searchParams.get('invite') || '').trim().toUpperCase();
    if (!inviteParam) return;
    let active = true;
    planService.previewInvite(inviteParam)
      .then((preview) => { if (active) setInvitePreview(preview); })
      .catch((err) => { if (active) setInviteError(err.message); })
      .finally(() => {
        if (!active) return;
        setBusyAction('');
        const next = new URLSearchParams(searchParams);
        next.delete('invite');
        setSearchParams(next, { replace: true });
      });
    return () => { active = false; };
  }, [searchParams, setSearchParams]);

  const runAction = async (key, action, closeDialog, successText = '') => {
    setBusyAction(key);
    setError('');
    setNotice('');
    try {
      await action();
      closeDialog?.();
      if (successText) setNotice(successText);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyAction('');
    }
  };

  const copyInviteCode = async (code) => {
    try {
      await navigator.clipboard.writeText(code);
      setNotice(`Đã sao chép mã mời ${code}.`);
      setError('');
    } catch {
      setError('Không thể sao chép mã mời vào bộ nhớ tạm.');
    }
  };

  const handlePreviewInvite = async (event) => {
    event.preventDefault();
    setInviteError('');
    setInvitePreview(null);
    setBusyAction('preview');
    try {
      setInvitePreview(await planService.previewInvite(inviteCode.trim().toUpperCase()));
    } catch (err) {
      setInviteError(err.message);
    } finally {
      setBusyAction('');
    }
  };

  const handleRequestJoin = async () => {
    setBusyAction('invite');
    setInviteError('');
    try {
      const result = await planService.requestToJoin(inviteCode.trim().toUpperCase());
      setInviteOpen(false);
      setInvitePreview(null);
      setInviteCode('');
      setActiveTab('joined');
      setNotice(result.status === 'active' ? 'Bạn đã là thành viên của plan.' : 'Đã gửi yêu cầu tham gia. Vui lòng chờ trưởng nhóm duyệt.');
      await load();
      if (result.status === 'active') {
        navigate(`/plans/${result.plan_id}`);
      }
    } catch (err) {
      setInviteError(err.message);
    } finally {
      setBusyAction('');
    }
  };

  const onTabKeyDown = (event, currentIndex) => {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    const nextIndex = event.key === 'Home' ? 0
      : event.key === 'End' ? TABS.length - 1
        : (currentIndex + (event.key === 'ArrowRight' ? 1 : TABS.length - 1)) % TABS.length;
    setActiveTab(TABS[nextIndex].id);
    document.getElementById(`my-plans-tab-${TABS[nextIndex].id}`)?.focus();
  };

  const approve = (planId, memberId) => runAction(
    `approve-${memberId}`,
    () => planService.approveMember(planId, memberId),
    undefined,
    'Đã duyệt thành viên tham gia plan.',
  );
  const reject = () => runAction(
    `reject-${toReject.id}`,
    () => planService.rejectMember(toReject.planId, toReject.id),
    () => setToReject(null),
    'Đã từ chối yêu cầu tham gia.',
  );
  const cancelRequest = () => runAction(
    `cancel-${toCancel.id}`,
    () => planService.cancelJoinRequest(toCancel.id),
    () => setToCancel(null),
    'Đã hủy yêu cầu tham gia.',
  );
  const leavePlan = () => runAction(
    `leave-${toLeave.id}`,
    () => planService.leave(toLeave.id),
    () => setToLeave(null),
    'Bạn đã rời plan.',
  );
  const deletePlan = () => runAction(
    `delete-${toDelete.id}`,
    () => planService.remove(toDelete.id),
    () => setToDelete(null),
    'Đã xóa plan.',
  );

  const goToPage = (targetPage) => {
    setTabPages((current) => ({ ...current, [activeTab]: targetPage }));
  };

  const tabCounts = {
    created: plans.created.length,
    joined: plans.joined.length + plans.pending.length,
    saved: plans.saved.length,
  };
  const createdWithRequests = plans.created.filter((plan) => plan.pending_requests?.length);

  return (
    <div className="page-shell my-plans-page">
      <header className="my-plans-heading">
        <div>
          <span className="my-plans-eyebrow">HÀNH TRÌNH CỦA BẠN</span>
          <h1>Plan của tôi</h1>
          <p>Quản lý các chuyến đi bạn đã tạo, đã lưu và đang tham gia.</p>
        </div>
        {activeTab === 'joined' && (
          <button type="button" className="btn btn-primary" onClick={() => {
            setInviteOpen(true);
            setInviteCode('');
            setInvitePreview(null);
            setInviteError('');
          }}>
            <Icon name="plus" size={18} /> Nhập mã mời để tham gia plan
          </button>
        )}
      </header>

      <div className="my-plans-tabs" role="tablist" aria-label="Danh sách plan">
        {TABS.map((tab, index) => (
          <button
            key={tab.id}
            id={`my-plans-tab-${tab.id}`}
            type="button"
            role="tab"
            aria-selected={activeTab === tab.id}
            aria-controls="my-plans-panel"
            tabIndex={activeTab === tab.id ? 0 : -1}
            className={`my-plans-tab ${activeTab === tab.id ? 'is-active' : ''}`}
            onClick={() => setActiveTab(tab.id)}
            onKeyDown={(event) => onTabKeyDown(event, index)}
          >
            {tab.label}<span className="my-plans-count">{tabCounts[tab.id]}</span>
          </button>
        ))}
      </div>

      {error && <div className="inline-error" role="alert">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}
      {loading ? (
        <LoadingStatus label="Đang tải danh sách plan..." />
      ) : (
        <section id="my-plans-panel" role="tabpanel" aria-labelledby={`my-plans-tab-${activeTab}`} tabIndex={0}>
          {activeTab === 'created' && (
            <>
              {plans.created.length === 0 ? (
                <EmptyState title="Bạn chưa tạo plan nào" message="Bắt đầu lên lịch cho chuyến đi tiếp theo." />
              ) : (
                <div className="account-plan-grid">
                  {plans.created.map((plan) => (
                    <AccountPlanCard key={plan.id} plan={plan} showStats={plan.visibility === 'public' && plan.status === 'active'}>
                      <span className={`account-plan-visibility ${plan.visibility === 'public' ? 'is-public' : ''}`}>
                        <Icon name={plan.visibility === 'public' ? 'globe' : 'lock'} size={14} />
                        {VISIBILITY_LABELS[plan.visibility] || 'Riêng tư'}
                      </span>
                      {plan.status === 'hidden_by_admin' && <span className="account-plan-status">Đang bị ẩn</span>}
                      <details className="account-plan-menu">
                        <summary aria-label={`Tùy chọn ${plan.title}`}><Icon name="more" size={18} /></summary>
                        <div>
                          {plan.invite_code && (
                            <button type="button" className="account-menu-neutral" onClick={(e) => {
                              e.currentTarget.closest('details')?.removeAttribute('open');
                              copyInviteCode(plan.invite_code);
                            }}>
                              <Icon name="share" size={15} /> Sao chép mã mời
                            </button>
                          )}
                          <button type="button" className="account-menu-neutral" onClick={() => navigate(`/plans/${plan.id}#members`)}>
                            <Icon name="users" size={15} /> Thành viên ({plan.active_member_count ?? 1})
                          </button>
                          <button type="button" onClick={() => setToDelete(plan)}>
                            <Icon name="trash" size={15} /> Xóa plan
                          </button>
                        </div>
                      </details>
                    </AccountPlanCard>
                  ))}
                  <Link to="/plans/new" className="create-plan-tile">
                    <span><Icon name="plus" size={22} /></span>
                    <strong>Tạo plan mới</strong>
                    <small>Bắt đầu lên lịch chuyến đi</small>
                  </Link>
                </div>
              )}
              {plans.created.length === 0 && (
                <Link to="/plans/new" className="create-plan-tile create-plan-tile-empty">
                  <span><Icon name="plus" size={22} /></span>
                  <strong>Tạo plan mới</strong>
                  <small>Bắt đầu lên lịch chuyến đi</small>
                </Link>
              )}
              {createdWithRequests.length > 0 && (
                <section className="account-approval-section" aria-labelledby="account-approval-title">
                  <div className="account-subheading">
                    <div>
                      <h2 id="account-approval-title">Yêu cầu tham gia đang chờ duyệt</h2>
                      <p>Duyệt thành viên đang chờ vào các plan bạn làm trưởng nhóm.</p>
                    </div>
                  </div>
                  <div className="account-approval-list">
                    {createdWithRequests.flatMap((plan) => plan.pending_requests.map((request) => (
                      <article key={request.id} className="account-approval-item">
                        <div className="account-requester-avatar">
                          {request.avatar_url
                            ? <img src={request.avatar_url} alt="" />
                            : <Icon name="users" size={20} />}
                        </div>
                        <div className="account-requester-info">
                          <strong>{request.name} <AchievementStars stars={request.achievement_stars} /></strong>
                          <span>{plan.title} · @{request.username}</span>
                        </div>
                        <div className="account-request-actions">
                          <button type="button" className="btn btn-sm btn-ghost" disabled={busyAction === `reject-${request.id}`} onClick={() => setToReject({ ...request, planId: plan.id, planTitle: plan.title })}>
                            Từ chối
                          </button>
                          <button type="button" className="btn btn-sm btn-primary" disabled={busyAction === `approve-${request.id}`} onClick={() => approve(plan.id, request.id)}>
                            {busyAction === `approve-${request.id}` ? 'Đang duyệt...' : 'Duyệt'}
                          </button>
                        </div>
                      </article>
                    )))}
                  </div>
                </section>
              )}
              {pagination.created?.pages > 1 && (
                <Pagination pagination={pagination.created} onChange={goToPage} />
              )}
            </>
          )}

          {activeTab === 'joined' && (
            <div className="account-tab-content">
              <div className="account-subheading">
                <div>
                  <h2>Đã tham gia</h2>
                  <p>Các plan mà trưởng nhóm đã duyệt cho bạn.</p>
                </div>
              </div>
              {plans.joined.length === 0 ? (
                <EmptyState title="Chưa tham gia plan nào" message="Nhập mã mời của trưởng nhóm để xin tham gia." />
              ) : (
                <div className="account-plan-grid">
                  {plans.joined.map((plan) => (
                    <AccountPlanCard key={plan.id} plan={plan} showStats={plan.visibility === 'public' && plan.status === 'active'}>
                      <span className={`account-plan-visibility ${plan.visibility === 'public' ? 'is-public' : ''}`}>
                        <Icon name={plan.visibility === 'public' ? 'globe' : 'lock'} size={14} />
                        {VISIBILITY_LABELS[plan.visibility] || 'Riêng tư'}
                      </span>
                      <button type="button" className="account-card-action account-card-action-danger" onClick={() => setToLeave(plan)}>
                        Rời plan
                      </button>
                    </AccountPlanCard>
                  ))}
                </div>
              )}

              {plans.pending.length > 0 && (
                <section className="account-pending-section" aria-labelledby="account-pending-title">
                  <div className="account-subheading">
                    <div>
                      <h2 id="account-pending-title">Đang chờ duyệt</h2>
                      <p>Yêu cầu sẽ chuyển sang “Đã tham gia” sau khi trưởng nhóm duyệt.</p>
                    </div>
                  </div>
                  <div className="account-plan-grid">
                    {plans.pending.map((plan) => (
                      <AccountPlanCard key={plan.membership_id} plan={plan} showStats={plan.visibility === 'public' && plan.status === 'active'}>
                        <span className="account-plan-status">{PLAN_MEMBER_STATUS_LABELS.pending}</span>
                        <button type="button" className="account-card-action" onClick={() => setToCancel(plan)}>
                          Hủy yêu cầu
                        </button>
                      </AccountPlanCard>
                    ))}
                  </div>
                </section>
              )}
              {pagination.joined?.pages > 1 && (
                <Pagination pagination={pagination.joined} onChange={goToPage} />
              )}
            </div>
          )}

          {activeTab === 'saved' && (
            <>
              {plans.saved.length === 0 ? (
                <EmptyState title="Chưa có plan đã lưu" message="Lưu plan công khai để xem lại ở đây." />
              ) : (
                <div className="account-plan-grid">
                  {plans.saved.map((plan) => plan.is_available ? (
                    <AccountPlanCard key={plan.id} plan={plan} showStats>
                      <span className="account-plan-visibility is-public"><Icon name="bookmark" size={14} />Đã lưu</span>
                      <button type="button" className="account-card-action" disabled={busyAction === `unsave-${plan.id}`} onClick={() => runAction(`unsave-${plan.id}`, () => planService.unsave(plan.id))}>
                        Bỏ lưu
                      </button>
                    </AccountPlanCard>
                  ) : (
                    <article key={plan.id} className="account-unavailable-card">
                      <div className="account-unavailable-icon"><Icon name="eye" size={20} /></div>
                      <div>
                        <span>Không còn khả dụng</span>
                        <h3>{plan.title || 'Plan đã lưu'}</h3>
                        <p>Plan đã chuyển riêng tư, bị ẩn hoặc không còn hoạt động.</p>
                      </div>
                      <button type="button" className="account-card-action" disabled={busyAction === `unsave-${plan.id}`} onClick={() => runAction(`unsave-${plan.id}`, () => planService.unsave(plan.id))}>
                        Bỏ lưu
                      </button>
                    </article>
                  ))}
                </div>
              )}
              {pagination.saved?.pages > 1 && (
                <Pagination pagination={pagination.saved} onChange={goToPage} />
              )}
            </>
          )}
        </section>
      )}

      {toDelete && (
        <Modal title="Xóa plan" onClose={() => setToDelete(null)}>
          <p>Xóa mềm plan <strong>{toDelete.title}</strong>? Dữ liệu vẫn được giữ lại nhưng plan sẽ không còn hiển thị.</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setToDelete(null)}>Hủy</button>
            <button type="button" className="btn btn-danger" disabled={busyAction === `delete-${toDelete.id}`} onClick={deletePlan}>Xóa plan</button>
          </div>
        </Modal>
      )}

      {toLeave && (
        <Modal title="Rời plan" onClose={() => setToLeave(null)}>
          <p>Bạn sẽ không còn xem được plan <strong>{toLeave.title}</strong> sau khi rời.</p>
          {toLeave.has_unsettled_costs && <p className="account-warning">Plan Premium còn khoản chi phí chưa tất toán. Dữ liệu chi phí sẽ được giữ lại để đối chiếu.</p>}
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setToLeave(null)}>Ở lại</button>
            <button type="button" className="btn btn-danger" disabled={busyAction === `leave-${toLeave.id}`} onClick={leavePlan}>Rời plan</button>
          </div>
        </Modal>
      )}

      {toCancel && (
        <Modal title="Hủy yêu cầu" onClose={() => setToCancel(null)}>
          <p>Hủy yêu cầu tham gia <strong>{toCancel.title}</strong>?</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setToCancel(null)}>Giữ yêu cầu</button>
            <button type="button" className="btn btn-danger" disabled={busyAction === `cancel-${toCancel.id}`} onClick={cancelRequest}>Hủy yêu cầu</button>
          </div>
        </Modal>
      )}

      {toReject && (
        <Modal title="Từ chối yêu cầu" onClose={() => setToReject(null)}>
          <p>Từ chối yêu cầu tham gia plan <strong>{toReject.planTitle}</strong> của <strong>{toReject.name}</strong>?</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setToReject(null)}>Quay lại</button>
            <button type="button" className="btn btn-danger" disabled={busyAction === `reject-${toReject.id}`} onClick={reject}>Từ chối</button>
          </div>
        </Modal>
      )}

      {inviteOpen && (
        <Modal title="Tham gia plan bằng mã mời" onClose={() => setInviteOpen(false)}>
          <p className="account-invite-lead">
            Nhập mã mời mà chủ plan đã gửi cho bạn. Bạn sẽ xem thông tin plan trước khi quyết định tham gia.
          </p>
          <form className="account-invite-form" onSubmit={handlePreviewInvite}>
            <label htmlFor="plan-invite-code">Mã mời</label>
            <div className="account-invite-input">
              <input
                id="plan-invite-code"
                name="invite_code"
                value={inviteCode}
                onChange={(event) => {
                  setInviteCode(event.target.value.toUpperCase());
                  setInvitePreview(null);
                  setInviteError('');
                }}
                maxLength={16}
                autoComplete="off"
                placeholder="Ví dụ: CD-12AB34CD"
                required
              />
              <button type="submit" className="btn btn-primary" disabled={busyAction === 'preview' || !inviteCode.trim()}>
                {busyAction === 'preview' ? 'Đang tìm...' : 'Xem plan'}
              </button>
            </div>
            <small className="account-invite-hint">
              Mã không phân biệt chữ hoa, chữ thường. Ví dụ: CD-12AB34CD
            </small>
          </form>

          <div className="account-invite-tip">
            Chưa có mã? Hãy nhờ chủ plan gửi link mời hoặc mã mời cho bạn.
          </div>

          {inviteError && <p className="account-invite-error" role="alert">{inviteError}</p>}

          {invitePreview && (
            <div className="account-invite-preview">
              <div className="account-invite-preview-meta">
                <span className={`account-plan-visibility ${invitePreview.visibility === 'public' ? 'is-public' : ''}`}>
                  <Icon name={invitePreview.visibility === 'public' ? 'globe' : 'lock'} size={13} />
                  {VISIBILITY_LABELS[invitePreview.visibility] || 'Riêng tư'}
                </span>
                {invitePreview.owner && (
                  <small>Trưởng nhóm: <strong>{invitePreview.owner.name}</strong> <AchievementStars stars={invitePreview.owner.achievement_stars} /></small>
                )}
              </div>

              <div className="account-invite-preview-card">
                <PlanCard
                  plan={invitePreview}
                  showStats={invitePreview.visibility === 'public'}
                  interactive={false}
                />
              </div>

              {invitePreview.membership_status === 'pending' && (
                <p className="account-invite-notice">Yêu cầu của bạn đang chờ trưởng nhóm duyệt.</p>
              )}
              {invitePreview.membership_status === 'active' && (
                <p className="account-invite-notice">
                  {invitePreview.is_owner ? 'Bạn là trưởng nhóm của plan này.' : 'Bạn đã là thành viên của plan này.'}
                </p>
              )}
              {['left', 'removed', 'rejected', 'cancelled'].includes(invitePreview.membership_status) && (
                <p className="account-invite-notice">
                  Trạng thái trước đó: {PLAN_MEMBER_STATUS_LABELS[invitePreview.membership_status]}. Bạn có thể gửi lại yêu cầu tham gia.
                </p>
              )}

              <div className="modal-actions">
                <button type="button" className="btn btn-ghost" onClick={() => setInviteOpen(false)}>Hủy</button>
                {invitePreview.membership_status === 'active' ? (
                  <button type="button" className="btn btn-primary" onClick={() => navigate(`/plans/${invitePreview.id}`)}>Mở plan</button>
                ) : invitePreview.membership_status === 'pending' ? (
                  <button type="button" className="btn btn-primary" onClick={() => { setInviteOpen(false); setActiveTab('joined'); }}>Xem yêu cầu</button>
                ) : (
                  <button type="button" className="btn btn-primary" disabled={busyAction === 'invite'} onClick={handleRequestJoin}>
                    {busyAction === 'invite' ? 'Đang gửi...' : 'Xin tham gia'}
                  </button>
                )}
              </div>
            </div>
          )}
        </Modal>
      )}
    </div>
  );
}

function AccountPlanCard({ plan, showStats, children }) {
  return (
    <article className="account-plan-card">
      <PlanCard plan={plan} showStats={showStats} budgetMode="estimated" />
      <div className="account-plan-footer">{children}</div>
    </article>
  );
}
