import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import Icon from '../components/Icons';
import { LoadingStatus } from '../components';
import { useAuth } from '../contexts/AuthContext';
import { creditService } from '../services/creditService';
import { PAYMENT_METHODS } from '../constants/enums';
import { PAYMENT_METHOD_LABELS, CREDIT_ORDER_STATUS_LABELS, formatVnd, formatDateTime } from '../constants/labels';
import { sanitizeReturnTo } from '../utils/planCreateDraft';
import './Premium.css';

const PACKAGE_UI = {
  credits_1: {
    title: 'Gói 1 lượt',
    description: 'Dành cho người chỉ cần một plan Premium cho chuyến sắp tới.',
    badge: '',
    save: '',
    variant: 'outline',
  },
  credits_10: {
    title: 'Gói 10 lượt',
    description: 'Dành cho người hay đi chơi cùng bạn bè, mỗi năm vài chuyến.',
    badge: 'Gợi ý cho người đi nhiều',
    save: 'Tiết kiệm 20% so với mua lẻ',
    variant: 'primary',
  },
  credits_20: {
    title: 'Gói 20 lượt',
    description: 'Dành cho người lên nhiều plan, giá mỗi lượt thấp nhất.',
    badge: '',
    save: 'Tiết kiệm 30% so với mua lẻ',
    variant: 'gold',
  },
};

const FEATURES = [
  '1 lượt tạo plan Premium hoặc nâng cấp plan',
  'Tính quãng đường & thời gian giữa các điểm liền kề',
  'Chi phí thực tế và trạng thái đóng tiền',
  'Trợ lý AI trong plan: 40 tin/plan, 15 tin/ngày',
  'Thành viên hưởng quyền lợi, không cần mua',
  'Dùng vĩnh viễn, không hết hạn',
];

const COMPARISON = [
  ['Tạo plan, route, địa điểm, chi phí dự tính', true, true],
  ['Chi phí thực tế và trạng thái đóng tiền', false, true],
  ['Tự tính quãng đường, thời gian giữa các điểm liền kề', false, true],
  ['Trợ lý AI trong plan', '5 tin nhắn / plan', '40 tin / plan · 15 tin/ngày'],
  ['Link đặt phòng, vé, di chuyển', true, true],
  ['Xem plan mẫu, bình luận, mini game', true, true],
];

const FAQ = [
  {
    question: 'Lượt tạo plan Premium có hết hạn không?',
    answer: 'Không. Lượt không hết hạn, và plan Premium đã tạo hoặc nâng cấp dùng vĩnh viễn, không phụ thuộc số lượt còn lại.',
  },
  {
    question: 'Mua lượt thanh toán thế nào?',
    answer: 'Mỗi đơn có mã riêng, hiệu lực 15 phút. Bạn quét VietQR hoặc chuyển khoản đúng số tiền, giữ nguyên nội dung. Hệ thống tự xác nhận khi nhận được tiền; nếu chuyển thiếu, sai nội dung hoặc quá hạn, đơn sẽ chuyển sang đối soát thủ công.',
  },
  {
    question: 'Trợ lý AI trong plan Premium khác gì plan Standard?',
    answer: 'Plan Standard có 5 tin nhắn trợ lý AI cho mỗi plan. Plan Premium có 40 tin nhắn mỗi plan, tối đa 15 tin mỗi ngày. Hạn mức dùng chung cho cả plan và chỉ trưởng nhóm dùng trợ lý AI.',
  },
  {
    question: 'Nâng cấp Standard lên Premium và hoàn lượt thế nào?',
    answer: 'Mở plan và nhấn nâng cấp lên Premium. Tốn 1 lượt, giữ nguyên route, thành viên và dữ liệu. Lượt chỉ được hoàn khi plan Premium bị quản trị viên ẩn hoặc đơn mua được hoàn tiền.',
  },
];

const compareCell = (value) => (
  typeof value === 'string'
    ? <span className="premium-compare-text">{value}</span>
    : value
      ? <Icon name="check" size={16} className="premium-yes" />
      : <Icon name="close" size={16} className="premium-no" />
);

const formatCountdown = (seconds) => {
  const safe = Math.max(0, Number(seconds) || 0);
  const minutes = Math.floor(safe / 60);
  const rest = safe % 60;
  return `${String(minutes).padStart(2, '0')}:${String(rest).padStart(2, '0')}`;
};

function CopyRow({ label, value, highlight = false, copied, onCopy }) {
  return (
    <div className={`payment-row${highlight ? ' is-highlight' : ''}`}>
      <span className="payment-row-label">{label}</span>
      <span className="payment-row-value">{value}</span>
      <button
        type="button"
        className="payment-copy"
        onClick={() => onCopy(String(value), label)}
      >
        {copied === label ? 'Đã sao chép' : 'Sao chép'}
      </button>
    </div>
  );
}

export default function Premium() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const returnTo = sanitizeReturnTo(searchParams.get('returnTo'));
  const isUpgradeReturn = returnTo.includes('upgrade=1');
  const { user, isAuthenticated, fetchCurrentUser } = useAuth();
  const [packages, setPackages] = useState([]);
  const [enabledMethods, setEnabledMethods] = useState(['bank']);
  const [loading, setLoading] = useState(true);
  const [method, setMethod] = useState('bank');
  const [buying, setBuying] = useState('');
  const [balance, setBalance] = useState(null);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [activeOrder, setActiveOrder] = useState(null);
  const [tick, setTick] = useState(0);
  const [checking, setChecking] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [copied, setCopied] = useState('');
  const [qrFailed, setQrFailed] = useState(false);
  const [feedback, setFeedback] = useState(null);
  const [reporting, setReporting] = useState(false);
  const [chatMessages, setChatMessages] = useState([]);
  const [chatText, setChatText] = useState('');

  useEffect(() => {
    let active = true;
    creditService.packages()
      .then((data) => {
        if (!active) return;
        setPackages(data.packages ?? []);
        const methods = data.enabled_payment_methods ?? [];
        if (methods.length > 0) {
          setEnabledMethods(methods);
          setMethod((current) => (methods.includes(current) ? current : methods[0]));
        }
      })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  // Lấy số dư mới nhất mỗi lần mở trang (dữ liệu nằm ở /auth/me -> stats).
  useEffect(() => {
    if (isAuthenticated) fetchCurrentUser();
  }, [isAuthenticated, fetchCurrentUser]);

  const credits = balance ?? user?.stats?.premium_credits ?? 0;

  const applyOrder = useCallback((data) => {
    setActiveOrder(data);
    setTick(0);
    setQrFailed(false);
    if (data?.status === 'success') {
      setFeedback(null);
      setBalance(data.balance ?? null);
      setMessage(`Đã nhận thanh toán. Bạn được cộng ${data.credits} lượt.`);
      fetchCurrentUser();
    }
  }, [fetchCurrentUser]);

  const loadChat = useCallback(async (orderId) => {
    try {
      const data = await creditService.messages(orderId);
      setChatMessages(data.messages ?? []);
    } catch {
      setChatMessages([]);
    }
  }, []);

  useEffect(() => {
    if (!isAuthenticated) return undefined;
    creditService.activeOrder()
      .then((data) => {
        if (data.order) applyOrder(data.order);
      })
      .catch(() => {});
    return undefined;
  }, [isAuthenticated, applyOrder]);

  useEffect(() => {
    if (activeOrder?.review_status === 'pending') {
      loadChat(activeOrder.order_id);
    }
  }, [activeOrder, loadChat]);

  const refreshOrder = useCallback(async (orderId) => {
    const data = await creditService.order(orderId);
    applyOrder(data);
    if (data.status === 'expired') {
      setError('Đơn đã hết hạn thanh toán. Nếu bạn đã chuyển tiền, đơn sẽ được đối soát thủ công.');
    }
    if (data.status === 'failed') {
      setError('Đơn không còn hiệu lực. Nếu bạn đã chuyển tiền, đơn sẽ được đối soát thủ công.');
    }
    return data;
  }, [applyOrder]);

  const buy = async (pkg) => {
    setMessage('');
    setError('');
    setFeedback(null);
    if (!isAuthenticated) {
      navigate('/login');
      return;
    }
    setBuying(pkg);
    try {
      const data = await creditService.createOrder(pkg, method);
      applyOrder(data);
      if (data.reused) {
        setMessage('Bạn đang có đơn chờ thanh toán. Hoàn tất hoặc hủy đơn đó trước khi tạo đơn mới.');
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setBuying('');
    }
  };

  const checkPayment = async () => {
    if (!activeOrder) return;
    setChecking(true);
    try {
      const data = await creditService.claimTransfer(activeOrder.order_id);
      applyOrder(data);
      if (data.status !== 'success') {
        const at = new Date().toLocaleTimeString('vi-VN', {
          hour: '2-digit', minute: '2-digit', second: '2-digit',
        });
        setFeedback({
          tone: 'info',
          text: `Chưa nhận được tiền cho đơn #${data.order_id} (kiểm tra lúc ${at}). Đã ghi nhận bạn báo chuyển khoản — hệ thống tự cộng lượt ngay khi tiền về và vẫn kiểm tra mỗi 8 giây. Quá 15 phút mà chưa thấy, đơn sẽ chuyển đối soát thủ công trong 24 giờ.`,
        });
      }
    } catch (err) {
      setFeedback({ tone: 'warn', text: err.message });
      // Đơn có thể vừa hết hạn/đã thanh toán ở server: đồng bộ lại giao diện.
      refreshOrder(activeOrder.order_id).catch(() => {});
    } finally {
      setChecking(false);
    }
  };

  const cancelPayment = async () => {
    if (!activeOrder) return;
    setFeedback(null);
    setCancelling(true);
    try {
      const data = await creditService.cancelOrder(activeOrder.order_id);
      applyOrder(data);
      setMessage('Đã hủy đơn. Bạn có thể tạo đơn mới.');
    } catch (err) {
      setFeedback({ tone: 'warn', text: err.message });
    } finally {
      setCancelling(false);
    }
  };

  const reportPaidIssue = async () => {
    if (!activeOrder) return;
    setReporting(true);
    setError('');
    try {
      const data = await creditService.reportIssue(activeOrder.order_id);
      applyOrder(data);
      setFeedback({
        tone: 'warn',
        text: 'Đơn đã chuyển sang chờ duyệt. Admin đã nhận thông báo và có thể chat trực tiếp với bạn.',
      });
    } catch (err) {
      setFeedback({ tone: 'warn', text: err.message });
    } finally {
      setReporting(false);
    }
  };

  const sendChat = async () => {
    if (!activeOrder || !chatText.trim()) return;
    try {
      await creditService.sendMessage(activeOrder.order_id, chatText.trim());
      setChatText('');
      await loadChat(activeOrder.order_id);
    } catch (err) {
      setFeedback({ tone: 'warn', text: err.message });
    }
  };

  const copy = async (value, label) => {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(label);
      window.setTimeout(() => setCopied(''), 1600);
    } catch {
      setError('Trình duyệt không cho phép sao chép tự động. Vui lòng chọn và sao chép thủ công.');
    }
  };

  // Đồng hồ đếm ngược chỉ chạy khi đơn còn chờ.
  useEffect(() => {
    if (!activeOrder || activeOrder.status !== 'pending') return undefined;
    const timer = window.setInterval(() => setTick((value) => value + 1), 1000);
    return () => window.clearInterval(timer);
  }, [activeOrder]);

  // Tự kiểm tra trạng thái mỗi 8 giây: lượt được cộng ngay khi webhook về dù khách không bấm.
  useEffect(() => {
    if (!activeOrder || activeOrder.status !== 'pending') return undefined;
    const timer = window.setInterval(() => {
      refreshOrder(activeOrder.order_id).catch(() => {});
    }, 8000);
    return () => window.clearInterval(timer);
  }, [activeOrder, refreshOrder]);

  const secondsLeft = activeOrder?.status === 'pending'
    ? Math.max(0, (activeOrder.seconds_left ?? 0) - tick)
    : 0;

  // Hết giờ trên màn hình thì hỏi lại server để cập nhật trạng thái hết hạn.
  useEffect(() => {
    if (!activeOrder || activeOrder.status !== 'pending' || secondsLeft > 0) return undefined;
    const timer = window.setTimeout(() => {
      refreshOrder(activeOrder.order_id).catch(() => {});
    }, 400);
    return () => window.clearTimeout(timer);
  }, [activeOrder, secondsLeft, refreshOrder]);

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải gói lượt..." /></div>;

  const transfer = activeOrder?.transfer;
  const isPaid = activeOrder?.status === 'success';
  const isPendingReview = activeOrder?.status === 'pending_review';
  const isClosed = activeOrder && ['expired', 'failed', 'refunded'].includes(activeOrder.status);

  return (
    <div className="page-shell premium-page">
      <section className="premium-hero">
        <span className="premium-eyebrow"><Icon name="premium" size={15} /> PREMIUM</span>
        <h1>Plan Standard miễn phí,<br />Premium mua theo lượt</h1>
        <p>
          Mỗi lượt dùng để tạo một plan Premium hoặc nâng cấp một plan Standard.
          Plan Premium dùng vĩnh viễn, mọi thành viên trong plan đều hưởng quyền lợi.
        </p>
        {isAuthenticated ? (
          <div className="premium-balance">
            <span>Số lượt còn lại</span>
            <strong>{balance !== null || user?.stats ? `${credits} lượt` : '…'}</strong>
            <Link to="/premium/history">Xem lịch sử mua và dùng lượt</Link>
          </div>
        ) : (
          <Link className="premium-login-link" to="/login">Đăng nhập để xem số lượt và mua lượt</Link>
        )}
      </section>

      {returnTo && (
        <div className="premium-return-banner" role="region" aria-label="Quay lại màn trước">
          <span>
            {isUpgradeReturn
              ? 'Bạn đang mua lượt để tiếp tục nâng cấp plan lên Premium. Sau khi mua xong, bạn sẽ quay lại đúng màn xác nhận nâng cấp.'
              : 'Bạn đang mua lượt để tiếp tục tạo plan. Thông tin bạn đã nhập đang được giữ nguyên và sẽ khôi phục ngay sau khi mua xong.'}
          </span>
          <button
            type="button"
            className="btn btn-ghost btn-sm"
            onClick={() => navigate(returnTo, { replace: true, state: { fromPremium: true, openUpgrade: isUpgradeReturn } })}
          >
            <Icon name="back" size={15} /> {isUpgradeReturn ? 'Quay lại plan' : 'Quay lại tạo plan'}
          </button>
        </div>
      )}

      {error && <div className="inline-error premium-feedback">{error}</div>}
      {message && <div className="inline-success premium-feedback" role="status">{message}</div>}

      <section className="premium-packages" aria-label="Các gói lượt Premium">
        {packages.map((pkg) => {
          const ui = PACKAGE_UI[pkg.package] ?? {
            title: `Gói ${pkg.credits} lượt`, description: '', badge: '', save: '', variant: 'outline',
          };
          return (
            <article key={pkg.package} className={`premium-card ${ui.variant === 'primary' ? 'is-featured' : ''}`}>
              {ui.badge && <span className="premium-card-badge">{ui.badge}</span>}
              <h2>{ui.title}</h2>
              <p className="premium-card-desc">{ui.description}</p>
              <div className="premium-price">
                <strong>{formatVnd(pkg.price_vnd)}</strong>
                <span>/ {pkg.credits} lượt</span>
              </div>
              {pkg.credits > 1 && (
                <small className="premium-price-per">{`Chỉ ${formatVnd(pkg.price_per_credit)} mỗi lượt`}</small>
              )}
              <ul className="premium-features">
                {FEATURES.map((feature) => (
                  <li key={feature}><Icon name="check" size={14} /> {feature}</li>
                ))}
              </ul>
              {ui.save && (
                <p className={`premium-save ${pkg.credits === 20 ? 'is-gold' : 'is-teal'}`}>{ui.save}</p>
              )}
              <button
                type="button"
                className={`premium-buy is-${ui.variant}`}
                onClick={() => buy(pkg.package)}
                disabled={buying !== ''}
              >
                {buying === pkg.package ? 'Đang tạo đơn...' : `Mua ${pkg.credits} lượt`}
              </button>
            </article>
          );
        })}
      </section>

      <div className="premium-payments" role="group" aria-label="Phương thức thanh toán">
        <span>Thanh toán</span>
        {PAYMENT_METHODS.map((value) => {
          const enabled = enabledMethods.includes(value);
          return (
            <button
              key={value}
              type="button"
              aria-pressed={method === value}
              disabled={!enabled}
              title={enabled ? '' : 'Phương thức này chưa được mở'}
              onClick={() => enabled && setMethod(value)}
            >
              {PAYMENT_METHOD_LABELS[value]}{enabled ? '' : ' (sắp hỗ trợ)'}
            </button>
          );
        })}
      </div>
      <p className="premium-mock-note">
        Thanh toán bằng chuyển khoản ngân hàng. Bấm mua chỉ tạo đơn chờ 15 phút; lượt được cộng
        sau khi hệ thống xác nhận đã nhận đủ tiền đúng nội dung.
      </p>

      {activeOrder && (
        <div className="payment-overlay" role="presentation">
          <div className="payment-panel" role="dialog" aria-modal="true" aria-labelledby="payment-title">
            <button
              type="button"
              className="payment-close"
              aria-label="Đóng"
              onClick={() => { setActiveOrder(null); setFeedback(null); }}
            >
              <Icon name="close" size={18} />
            </button>

            {isPaid ? (
              <div className="payment-success">
                <span className="payment-success-icon"><Icon name="check" size={26} /></span>
                <h2 id="payment-title">Đã nhận thanh toán</h2>
                <p>
                  Đơn #{activeOrder.order_id} đã được xác nhận. Bạn được cộng <strong>{activeOrder.credits} lượt</strong>.
                  Số dư hiện tại: <strong>{activeOrder.balance ?? credits} lượt</strong>.
                </p>
                {activeOrder.review_status === 'pending' ? (
                  <>
                    <p className="payment-feedback is-warn" role="status">
                      Đơn đang chờ admin duyệt. Bạn có thể chat trực tiếp với admin.
                    </p>
                    <div className="payment-chat">
                      <div className="payment-chat-list" aria-live="polite">
                        {chatMessages.map((item) => (
                          <div key={item.id} className={`payment-chat-message${item.is_admin ? ' is-admin' : ''}`}>
                            <strong>{item.is_admin ? 'Admin' : 'Bạn'}</strong>
                            <p>{item.message}</p>
                          </div>
                        ))}
                      </div>
                      <div className="payment-chat-compose">
                        <input
                          value={chatText}
                          onChange={(event) => setChatText(event.target.value)}
                          placeholder="Nhắn cho admin..."
                          onKeyDown={(event) => { if (event.key === 'Enter') sendChat(); }}
                        />
                        <button type="button" className="btn btn-ghost" onClick={sendChat}>Gửi</button>
                      </div>
                    </div>
                  </>
                ) : (
                  <button
                    type="button"
                    className="btn btn-ghost"
                    onClick={reportPaidIssue}
                    disabled={reporting}
                  >
                    {reporting ? 'Đang gửi báo lỗi...' : 'Báo lỗi đơn đã thanh toán'}
                  </button>
                )}
                <div className="payment-actions">
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => {
                      if (!returnTo) {
                        navigate('/plans/new');
                        return;
                      }
                      navigate(returnTo, {
                        replace: true,
                        state: {
                          fromPremium: true,
                          openUpgrade: isUpgradeReturn,
                          creditPurchased: { credits: activeOrder.credits, balance: activeOrder.balance ?? credits },
                        },
                      });
                    }}
                  >
                    {returnTo ? 'Tiếp tục nâng cấp plan' : 'Tạo plan Premium'}
                  </button>
                  <button type="button" className="btn btn-ghost" onClick={() => setActiveOrder(null)}>
                    Đóng
                  </button>
                </div>
              </div>
            ) : isPendingReview ? (
              <div className="payment-success">
                <span className="payment-success-icon"><Icon name="comment" size={26} /></span>
                <h2 id="payment-title">Đơn đang chờ duyệt</h2>
                <p>Đơn #{activeOrder.order_id} đã được gửi cho admin. Bạn có thể chat trực tiếp với admin tại đây.</p>
                <div className="payment-chat">
                  <div className="payment-chat-list" aria-live="polite">
                    {chatMessages.map((item) => (
                      <div key={item.id} className={`payment-chat-message${item.is_admin ? ' is-admin' : ''}`}>
                        <strong>{item.is_admin ? 'Admin' : 'Bạn'}</strong>
                        <p>{item.message}</p>
                      </div>
                    ))}
                  </div>
                  <div className="payment-chat-compose">
                    <input
                      value={chatText}
                      onChange={(event) => setChatText(event.target.value)}
                      placeholder="Nhắn cho admin..."
                      onKeyDown={(event) => { if (event.key === 'Enter') sendChat(); }}
                    />
                    <button type="button" className="btn btn-ghost" onClick={sendChat}>Gửi</button>
                  </div>
                </div>
                <div className="payment-actions">
                  <button type="button" className="btn btn-ghost" onClick={() => setActiveOrder(null)}>Đóng</button>
                </div>
              </div>
            ) : isClosed ? (
              <div className="payment-closed">
                <h2 id="payment-title">{CREDIT_ORDER_STATUS_LABELS[activeOrder.status] ?? 'Đơn không thành công'}</h2>
                <p>
                  Đơn #{activeOrder.order_id} ({activeOrder.credits} lượt) không còn hiệu lực.
                  Nếu bạn đã chuyển tiền, đừng chuyển thêm — đội ngũ sẽ đối soát sao kê và xử lý trong 24 giờ.
                </p>
                {activeOrder.received_amount !== null && (
                  <p>Số tiền đã ghi nhận: <strong>{formatVnd(activeOrder.received_amount)}</strong>.</p>
                )}
                <div className="payment-actions">
                  <button type="button" className="btn btn-primary" onClick={() => buy(activeOrder.package)}>
                    Tạo đơn mới
                  </button>
                  <button type="button" className="btn btn-ghost" onClick={() => setActiveOrder(null)}>
                    Đóng
                  </button>
                </div>
              </div>
            ) : (
              <>
                <span className="payment-eyebrow">Đơn #{activeOrder.order_id}</span>
                <h2 id="payment-title">Chuyển khoản mua {activeOrder.credits} lượt Premium</h2>
                <p className="payment-sub">
                  Tạo lúc {formatDateTime(activeOrder.created_at)} · {CREDIT_ORDER_STATUS_LABELS[activeOrder.status]}
                </p>

                <div className="payment-body">
                  <div className="payment-qr">
                    {!qrFailed && transfer?.qr_url ? (
                      <img
                        src={transfer.qr_url}
                        alt={`Mã VietQR chuyển ${formatVnd(activeOrder.amount)} tới ${transfer.account_number}`}
                        onError={() => setQrFailed(true)}
                      />
                    ) : (
                      <p className="payment-qr-fallback">
                        Không tải được ảnh QR. Bạn vẫn có thể chuyển khoản thủ công theo thông tin bên cạnh.
                      </p>
                    )}
                  </div>

                  <div className="payment-fields">
                    <CopyRow label="Ngân hàng" value={`${transfer?.bank_name ?? ''} (${transfer?.bank_code ?? ''})`} copied={copied} onCopy={copy} />
                    <CopyRow label="Số tài khoản" value={transfer?.account_number ?? ''} copied={copied} onCopy={copy} />
                    <CopyRow label="Chủ tài khoản" value={transfer?.account_name ?? ''} copied={copied} onCopy={copy} />
                    <CopyRow
                      label="Số tiền"
                      value={formatVnd(transfer?.amount ?? activeOrder.amount)}
                      highlight
                      copied={copied}
                      onCopy={() => copy(String(transfer?.amount ?? activeOrder.amount), 'Số tiền')}
                    />
                    <CopyRow
                      label="Nội dung"
                      value={transfer?.content ?? activeOrder.transaction_ref}
                      highlight
                      copied={copied}
                      onCopy={() => copy(transfer?.content ?? activeOrder.transaction_ref, 'Nội dung')}
                    />
                  </div>
                </div>

                <p className="payment-warning">
                  Giữ nguyên nội dung chuyển khoản để hệ thống khớp đơn. Chuyển thiếu tiền, sai nội dung
                  hoặc quá hạn sẽ phải đối soát thủ công; chuyển thừa sẽ được hoàn phần thừa.
                </p>

                <div className={`payment-countdown${secondsLeft === 0 ? ' is-expired' : ''}`}>
                  {secondsLeft > 0
                    ? <>Còn <strong>{formatCountdown(secondsLeft)}</strong> để hoàn tất. Hệ thống tự xác nhận khi nhận được tiền.</>
                    : <>Đơn đã hết thời gian thanh toán. Bấm kiểm tra để cập nhật trạng thái.</>}
                </div>

                {feedback && (
                  <p className={`payment-feedback is-${feedback.tone}`} role="status">{feedback.text}</p>
                )}

                <div className="payment-actions">
                  <button type="button" className="btn btn-primary" onClick={checkPayment} disabled={checking}>
                    {checking ? 'Đang kiểm tra...' : 'Tôi đã chuyển khoản'}
                  </button>
                  <button type="button" className="btn btn-ghost" onClick={cancelPayment} disabled={cancelling}>
                    {cancelling ? 'Đang hủy...' : 'Hủy đơn'}
                  </button>
                </div>
              </>
            )}
          </div>
        </div>
      )}

      <section className="premium-section">
        <h2>So sánh plan Standard và plan Premium</h2>
        <div className="premium-compare-wrap">
          <table className="premium-compare">
            <thead>
              <tr>
                <th>Tính năng</th>
                <th>Plan Standard (miễn phí)</th>
                <th>Plan Premium (tốn 1 lượt)</th>
              </tr>
            </thead>
            <tbody>
              {COMPARISON.map(([feature, standard, premium]) => (
                <tr key={feature}>
                  <td>{feature}</td>
                  <td>{compareCell(standard)}</td>
                  <td>{compareCell(premium)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className="premium-section">
        <h2>Câu hỏi thường gặp</h2>
        <div className="premium-faq">
          {FAQ.map((item) => (
            <details key={item.question}>
              <summary>{item.question}</summary>
              <p>{item.answer}</p>
            </details>
          ))}
        </div>
      </section>
    </div>
  );
}
