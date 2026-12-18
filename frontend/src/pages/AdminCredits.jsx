import { useCallback, useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import Icon from '../components/Icons';
import { LoadingStatus, EmptyState } from '../components';
import { creditService } from '../services/creditService';
import { CREDIT_PACKAGE_LABELS, CREDIT_ORDER_STATUS_LABELS, formatVnd, formatDateTime } from '../constants/labels';
import './AdminCredits.css';

export default function AdminCredits() {
  const { orderId } = useParams();
  const [orders, setOrders] = useState([]);
  const [selected, setSelected] = useState(null);
  const [messages, setMessages] = useState([]);
  const [message, setMessage] = useState('');
  const [receivedAmount, setReceivedAmount] = useState('');
  const [note, setNote] = useState('');
  const [grantPackage, setGrantPackage] = useState('credits_1');
  const [pendingCount, setPendingCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const loadMessages = useCallback(async (id) => {
    if (!id) return;
    const data = await creditService.adminMessages(id);
    setMessages(data.messages ?? []);
  }, []);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const data = await creditService.adminOrders({ status: 'pending_review', per_page: 50 });
      setOrders(data.orders ?? []);
      setPendingCount(data.pagination?.total ?? 0);
      if (orderId) {
        const detail = await creditService.adminOrder(orderId);
        setSelected(detail);
        setReceivedAmount(String(detail.amount ?? ''));
        await loadMessages(orderId);
      } else if (data.orders?.length) {
        setSelected(await creditService.adminOrder(data.orders[0].order_id));
        setReceivedAmount(String(data.orders[0].amount ?? ''));
        await loadMessages(data.orders[0].order_id);
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [orderId, loadMessages]);

  useEffect(() => { load(); }, [load]);

  const selectOrder = async (order) => {
    setBusy('loading');
    setError('');
    try {
      const detail = await creditService.adminOrder(order.order_id);
      setSelected(detail);
      setReceivedAmount(String(detail.amount ?? ''));
      await loadMessages(order.order_id);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const approve = async () => {
    if (!selected) return;
    setBusy('approve');
    setError('');
    try {
      await creditService.approveReview(selected.order_id, Number(receivedAmount), note);
      setNotice('Đã duyệt thanh toán và cộng lượt.');
      window.dispatchEvent(new Event('admin-queues:changed'));
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const reject = async () => {
    if (!selected) return;
    setBusy('reject');
    setError('');
    try {
      await creditService.rejectReview(selected.order_id, note);
      setNotice('Đã từ chối báo lỗi; đơn chuyển sang Hủy.');
      window.dispatchEvent(new Event('admin-queues:changed'));
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const sendMessage = async () => {
    if (!selected || !message.trim()) return;
    setBusy('chat');
    setError('');
    try {
      await creditService.sendAdminMessage(selected.order_id, message.trim());
      setMessage('');
      await loadMessages(selected.order_id);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const grantSelf = async () => {
    setBusy('grant');
    setError('');
    try {
      const data = await creditService.grantAdminSelf(grantPackage, note);
      setNotice(`Đã cộng ${data.credits} lượt. Số dư mới: ${data.balance} lượt.`);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải đơn đối soát..." /></div>;

  return (
    <div className="page-shell admin-credits-page">
      <div className="admin-credits-head">
        <div>
          <span className="admin-credits-eyebrow">QUẢN TRỊ THANH TOÁN</span>
          <h1>Đơn mua lượt Premium {pendingCount > 0 && <span className="admin-page-count" aria-label={`${pendingCount} đơn chờ đối soát`}>{pendingCount > 99 ? '99+' : pendingCount}</span>}</h1>
        </div>
        <div className="admin-grant-card">
          <strong>Cộng lượt cho tài khoản admin</strong>
          <select value={grantPackage} onChange={(event) => setGrantPackage(event.target.value)}>
            {Object.entries(CREDIT_PACKAGE_LABELS).map(([value, label]) => (
              <option key={value} value={value}>{label}</option>
            ))}
          </select>
          <button type="button" className="btn btn-primary" onClick={grantSelf} disabled={busy === 'grant'}>
            {busy === 'grant' ? 'Đang cộng...' : 'Cộng lượt'}
          </button>
        </div>
      </div>

      {error && <div className="inline-error" role="alert">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}

      {orders.length === 0 ? (
        <EmptyState title="Không có đơn chờ duyệt" message="Các đơn báo lỗi thanh toán sẽ xuất hiện tại đây." />
      ) : (
        <div className="admin-credits-layout">
          <aside className="admin-order-list" aria-label="Danh sách đơn chờ duyệt">
            {orders.map((order) => (
              <button
                type="button"
                key={order.order_id}
                className={`admin-order-item${selected?.order_id === order.order_id ? ' is-selected' : ''}`}
                onClick={() => selectOrder(order)}
              >
                <strong>Đơn #{order.order_id}</strong>
                <span>{order.user?.name || order.user?.username || order.user?.email}</span>
                <span>{CREDIT_PACKAGE_LABELS[order.package]} · {formatVnd(order.amount)}</span>
                <small>{CREDIT_ORDER_STATUS_LABELS[order.status] || order.status}</small>
              </button>
            ))}
          </aside>

          {selected && (
            <section className="admin-order-detail">
              <div className="admin-order-summary">
                <div>
                  <h2>Đơn #{selected.order_id}</h2>
                  <p>{selected.user?.name || selected.user?.username || selected.user?.email}</p>
                  <p>{CREDIT_PACKAGE_LABELS[selected.package]} · {formatVnd(selected.amount)}</p>
                </div>
                <span className="admin-review-status">Chờ duyệt</span>
              </div>

              <div className="admin-order-fields">
                <label>Số tiền nhận được
                  <input type="number" min="0" value={receivedAmount} onChange={(event) => setReceivedAmount(event.target.value)} />
                </label>
                <label>Ghi chú
                  <textarea rows="3" value={note} onChange={(event) => setNote(event.target.value)} />
                </label>
              </div>

              <div className="admin-review-actions">
                <button type="button" className="btn btn-primary" onClick={approve} disabled={busy === 'approve'}>
                  {busy === 'approve' ? 'Đang duyệt...' : 'Duyệt và cộng lượt'}
                </button>
                <button type="button" className="btn btn-ghost" onClick={reject} disabled={busy === 'reject'}>
                  {busy === 'reject' ? 'Đang từ chối...' : 'Không duyệt'}
                </button>
              </div>

              <div className="admin-chat">
                <h3>Chat với khách hàng</h3>
                <div className="admin-chat-list" aria-live="polite">
                  {messages.map((item) => (
                    <div key={item.id} className={`admin-chat-message${item.is_admin ? ' is-admin' : ''}`}>
                      <strong>{item.is_admin ? 'Admin' : item.sender}</strong>
                      <p>{item.message}</p>
                      <time>{formatDateTime(item.created_at)}</time>
                    </div>
                  ))}
                </div>
                <div className="admin-chat-compose">
                  <input
                    value={message}
                    onChange={(event) => setMessage(event.target.value)}
                    placeholder="Nhắn cho khách..."
                    onKeyDown={(event) => { if (event.key === 'Enter') sendMessage(); }}
                  />
                  <button type="button" className="btn btn-primary" onClick={sendMessage} disabled={busy === 'chat'}>
                    <Icon name="comment" size={16} /> Gửi
                  </button>
                </div>
              </div>
            </section>
          )}
        </div>
      )}
    </div>
  );
}
