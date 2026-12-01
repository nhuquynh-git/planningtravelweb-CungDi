import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { EmptyState, LoadingStatus, Modal, PlanCard } from '../components';
import { planService } from '../services/planService';
import { VISIBILITY_LABELS } from '../constants/labels';
import './MyPlans.css';

const EMPTY_PLANS = { created: [], joined: [], pending: [], saved: [] };
const TABS = [
  { id: 'created', label: 'Đã tạo' },
  { id: 'joined', label: 'Tham gia' },
  { id: 'saved', label: 'Đã lưu' },
];

export default function MyPlans() {
  const navigate = useNavigate();
  const [plans, setPlans] = useState(EMPTY_PLANS);
  const [activeTab, setActiveTab] = useState('created');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [toDelete, setToDelete] = useState(null);
  const [toLeave, setToLeave] = useState(null);
  const [toCancel, setToCancel] = useState(null);
  const [toReject, setToReject] = useState(null);
  const [busyAction, setBusyAction] = useState('');
  const [inviteOpen, setInviteOpen] = useState(false);
  const [inviteCode, setInviteCode] = useState('');
  const [invitePreview, setInvitePreview] = useState(null);
  const [inviteError, setInviteError] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      setPlans({ ...EMPTY_PLANS, ...await planService.mine() });
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    let active = true;
    planService.mine()
      .then((result) => { if (active) setPlans({ ...EMPTY_PLANS, ...result }); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  const runAction = async (key, action, closeDialog) => {
    setBusyAction(key);
    setError('');
    try {
      await action();
      closeDialog?.();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyAction('');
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
  );
  const reject = () => runAction(
    `reject-${toReject.id}`,
    () => planService.rejectMember(toReject.planId, toReject.id),
    () => setToReject(null),
  );
  const cancelRequest = () => runAction(
    `cancel-${toCancel.id}`,
    () => planService.cancelJoinRequest(toCancel.id),
    () => setToCancel(null),
  );
  const leavePlan = () => runAction(
    `leave-${toLeave.id}`,
    () => planService.leave(toLeave.id),
    () => setToLeave(null),
  );
  const deletePlan = () => runAction(
    `delete-${toDelete.id}`,
    () => planService.remove(toDelete.id),
    () => setToDelete(null),
  );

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
          <p>Quản lý chuyến đi bạn đã tạo, tham gia hoặc lưu lại.</p>
        </div>
        {activeTab === 'joined' && (
          <button type="button" className="btn btn-primary" onClick={() => {
            setInviteOpen(true);
            setInviteCode('');
            setInvitePreview(null);
            setInviteError('');
          }}>
            <Icon name="plus" size={18} /> Nhập mã mới để tham gia plan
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
                      <h2 id="account-approval-title">Yêu cầu tham gia</h2>
                      <p>Duyệt thành viên đang chờ vào các plan bạn tạo.</p>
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
                          <strong>{request.name}</strong>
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
                      <button type="button" className="account-card-action" onClick={() => setToLeave(plan)}>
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
                        <span className="account-plan-status">Chờ duyệt</span>
                        <button type="button" className="account-card-action" onClick={() => setToCancel(plan)}>
                          Hủy yêu cầu
                        </button>
                      </AccountPlanCard>
                    ))}
                  </div>
                </section>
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
                Xem plan
              </button>
            </div>
          </form>
          {inviteError && <p className="account-invite-error" role="alert">{inviteError}</p>}
          {invitePreview && (
            <div className="account-invite-preview">
              <span>{invitePreview.visibility === 'public' ? 'Công khai' : 'Riêng tư'}</span>
              <h4>{invitePreview.title}</h4>
              <p>{invitePreview.destination || 'Chưa cập nhật điểm đến'}</p>
              {invitePreview.description && <p>{invitePreview.description}</p>}
              {invitePreview.owner && <small>Trưởng nhóm: {invitePreview.owner.name}</small>}
              {invitePreview.membership_status === 'pending' && <p className="account-invite-notice">Yêu cầu của bạn đang chờ trưởng nhóm duyệt.</p>}
              {invitePreview.membership_status === 'active' && <p className="account-invite-notice">Bạn đã là thành viên của plan này.</p>}
              <div className="modal-actions">
                {invitePreview.membership_status === 'active' ? (
                  <button type="button" className="btn btn-primary" onClick={() => navigate(`/plans/${invitePreview.id}`)}>Mở plan</button>
                ) : invitePreview.membership_status === 'pending' ? (
                  <button type="button" className="btn btn-ghost" onClick={() => { setInviteOpen(false); setActiveTab('joined'); }}>Xem yêu cầu</button>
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
      <PlanCard plan={plan} showStats={showStats} />
      <div className="account-plan-footer">{children}</div>
    </article>
  );
}
