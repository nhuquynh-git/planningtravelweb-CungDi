import { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import Icon from '../components/Icons';
import { LoadingStatus } from '../components';
import { useAuth } from '../contexts/AuthContext';
import { creditService } from '../services/creditService';
import { PAYMENT_METHODS } from '../constants/enums';
import { PAYMENT_METHOD_LABELS, formatVnd } from '../constants/labels';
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
  'Tính quãng đường & thời gian từ điểm mốc',
  'Chi phí thực tế và trạng thái đóng tiền',
  'Trợ lý AI trong plan: 40 tin/plan, 15 tin/ngày',
  'Thành viên hưởng quyền lợi, không cần mua',
  'Dùng vĩnh viễn, không hết hạn',
];

const COMPARISON = [
  ['Tạo plan, route, địa điểm, chi phí dự tính', true, true],
  ['Chi phí thực tế và trạng thái đóng tiền', false, true],
  ['Tự tính quãng đường, thời gian từ điểm mốc', false, true],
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
    question: 'Trợ lý AI trong plan Premium khác gì plan Standard?',
    answer: 'Plan Standard có 5 tin nhắn trợ lý AI cho mỗi plan. Plan Premium có 40 tin nhắn mỗi plan, tối đa 15 tin mỗi ngày. Hạn mức dùng chung cho cả plan và chỉ trưởng nhóm dùng trợ lý AI.',
  },
  {
    question: 'Thành viên trong nhóm có phải mua lượt không?',
    answer: 'Không. Chỉ trưởng nhóm tốn lượt. Mọi thành viên trong plan Premium đều hưởng quyền lợi của plan.',
  },
  {
    question: 'Nâng cấp Standard lên Premium và hoàn lượt thế nào?',
    answer: 'Mở plan và nhấn nâng cấp lên Premium. Tốn 1 lượt, giữ nguyên route, thành viên và dữ liệu. Lượt chỉ được hoàn khi plan Premium bị quản trị viên ẩn.',
  },
];

const compareCell = (value) => (
  typeof value === 'string'
    ? <span className="premium-compare-text">{value}</span>
    : value
      ? <Icon name="check" size={16} className="premium-yes" />
      : <Icon name="close" size={16} className="premium-no" />
);

export default function Premium() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const returnTo = sanitizeReturnTo(searchParams.get('returnTo'));
  const isUpgradeReturn = returnTo.includes('upgrade=1');
  const { user, isAuthenticated, fetchCurrentUser } = useAuth();
  const [packages, setPackages] = useState([]);
  const [loading, setLoading] = useState(true);
  const [method, setMethod] = useState('momo');
  const [buying, setBuying] = useState('');
  const [balance, setBalance] = useState(null);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    creditService.packages()
      .then((data) => { if (active) setPackages(data.packages ?? []); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  // Lấy số dư mới nhất mỗi lần mở trang (dữ liệu nằm ở /auth/me -> stats).
  useEffect(() => {
    if (isAuthenticated) fetchCurrentUser();
  }, [isAuthenticated, fetchCurrentUser]);

  const credits = balance ?? user?.stats?.premium_credits ?? 0;

  const buy = async (pkg) => {
    setMessage('');
    setError('');
    if (!isAuthenticated) {
      navigate('/login');
      return;
    }
    setBuying(pkg);
    try {
      const result = await creditService.purchase(pkg, method);
      setBalance(result.balance);
      setMessage(`Đã mua ${result.credits} lượt. Bạn hiện có ${result.balance} lượt.`);
      await fetchCurrentUser();
      if (returnTo) {
        navigate(returnTo, {
          replace: true,
          state: {
            fromPremium: true,
            openUpgrade: isUpgradeReturn,
            creditPurchased: { credits: result.credits, balance: result.balance },
          },
        });
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setBuying('');
    }
  };

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải gói lượt..." /></div>;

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
                {buying === pkg.package ? 'Đang mua...' : `Mua ${pkg.credits} lượt`}
              </button>
            </article>
          );
        })}
      </section>

      <div className="premium-payments" role="group" aria-label="Phương thức thanh toán">
        <span>Thanh toán</span>
        {PAYMENT_METHODS.map((value) => (
          <button
            key={value}
            type="button"
            aria-pressed={method === value}
            onClick={() => setMethod(value)}
          >
            {PAYMENT_METHOD_LABELS[value]}
          </button>
        ))}
      </div>
      <p className="premium-mock-note">Cổng thanh toán sẽ được nối ở giai đoạn sau; hiện tại bấm mua là cộng lượt ngay.</p>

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
