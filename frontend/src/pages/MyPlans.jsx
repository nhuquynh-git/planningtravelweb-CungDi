import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { Modal, LoadingStatus, EmptyState } from '../components';
import { planService } from '../services/planService';
import { VISIBILITY_LABELS, PLAN_TYPE_LABELS, formatVnd } from '../constants/labels';

export default function MyPlans() {
  const navigate = useNavigate();
  const [plans, setPlans] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [toDelete, setToDelete] = useState(null);
  const [busy, setBusy] = useState(false);

  const fetchPlans = () => planService.mine()
    .then(setPlans)
    .catch((err) => setError(err.message))
    .finally(() => setLoading(false));
  const load = () => { setLoading(true); fetchPlans(); };
  useEffect(() => { fetchPlans(); }, []);

  const confirmDelete = async () => {
    setBusy(true);
    try {
      await planService.remove(toDelete.id);
      setToDelete(null);
      load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-shell">
      <div className="page-heading">
        <div>
          <h2>Plan của tôi</h2>
          <p>Quản lý các chuyến đi bạn đã tạo hoặc tham gia.</p>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => navigate('/plans/new')}>
          <Icon name="plus" size={18} /> Tạo plan mới
        </button>
      </div>

      {error && <div className="inline-error">{error}</div>}
      {loading && <LoadingStatus label="Đang tải plan..." />}
      {!loading && plans.length === 0 && (
        <EmptyState title="Chưa có plan" message="Bắt đầu bằng một plan Standard miễn phí." />
      )}

      <div className="my-plan-list">
        {plans.map((plan) => (
          <article key={plan.id} className="my-plan-item">
            <div className="my-plan-icon"><Icon name="plan" size={22} /></div>
            <div className="my-plan-info">
              <Link to={`/plans/${plan.id}`}>{plan.title}</Link>
              <span>{plan.destination || plan.destination_name} · {PLAN_TYPE_LABELS[plan.type] || plan.type}</span>
            </div>
            <div className="my-plan-meta">
              <span className={`badge ${plan.visibility === 'public' ? 'badge-public' : ''}`}>
                {plan.visibility === 'public' ? <Icon name="globe" size={14} /> : <Icon name="lock" size={14} />}
                {VISIBILITY_LABELS[plan.visibility] || 'Riêng tư'}
              </span>
              <strong>{formatVnd(plan.estimated_total_cost ?? 0)}</strong>
            </div>
            <div className="my-plan-actions">
              <Link className="btn btn-sm btn-ghost" to={`/plans/${plan.id}`}>Mở</Link>
              <button type="button" className="btn btn-sm btn-danger-ghost" onClick={() => setToDelete(plan)}>
                <Icon name="trash" size={16} /> Xóa
              </button>
            </div>
          </article>
        ))}
      </div>

      {toDelete && (
        <Modal title="Xóa plan" onClose={() => setToDelete(null)}>
          <p>Xóa mềm plan <strong>{toDelete.title}</strong>? Dữ liệu vẫn được giữ lại nhưng plan sẽ không còn hiển thị.</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setToDelete(null)}>Hủy</button>
            <button type="button" className="btn btn-danger" disabled={busy} onClick={confirmDelete}>Xóa plan</button>
          </div>
        </Modal>
      )}
    </div>
  );
}
