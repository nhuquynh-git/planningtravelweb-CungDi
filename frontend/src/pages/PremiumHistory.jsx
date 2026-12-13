import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Icon from '../components/Icons';
import { EmptyState, LoadingStatus } from '../components';
import { creditService } from '../services/creditService';
import { CREDIT_LEDGER_TYPES } from '../constants/enums';
import {
  CREDIT_LEDGER_TYPE_LABELS,
  CREDIT_PACKAGE_LABELS,
  CREDIT_ORDER_STATUS_LABELS,
  PAYMENT_METHOD_LABELS,
  formatVnd,
} from '../constants/labels';
import './PremiumHistory.css';

const PER_PAGE = 20;

const formatDateTime = (value) => {
  if (!value) return '—';
  const parsed = new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`);
  if (Number.isNaN(parsed.getTime())) return value;
  return parsed.toLocaleString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const renderDescription = (entry) => {
  if (entry.type === 'purchase') {
    const pkgLabel = CREDIT_PACKAGE_LABELS[entry.package] || entry.package || 'Gói lượt';
    const methodLabel = PAYMENT_METHOD_LABELS[entry.payment_method] || entry.payment_method;
    const price = entry.amount_paid !== null ? ` · ${formatVnd(entry.amount_paid)}` : '';
    return (
      <span>
        {pkgLabel}{methodLabel ? ` (${methodLabel})` : ''}{price}
      </span>
    );
  }
  if (entry.plan_id && entry.plan_title) {
    return (
      <span>
        Plan: <Link to={`/plans/${entry.plan_id}`}>{entry.plan_title}</Link>
      </span>
    );
  }
  if (entry.plan_id) {
    return <span>Plan #{entry.plan_id}</span>;
  }
  return <span>Hệ thống điều chỉnh số dư</span>;
};

export default function PremiumHistory() {
  const [page, setPage] = useState(1);
  const [filter, setFilter] = useState('all');
  const [data, setData] = useState({
    balance: 0,
    items: [],
    pagination: { page: 1, per_page: PER_PAGE, total: 0, pages: 1 },
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [orders, setOrders] = useState([]);
  const [orderLoading, setOrderLoading] = useState(true);

  useEffect(() => {
    let active = true;
    creditService.history(page, PER_PAGE)
      .then((result) => {
        if (!active) return;
        setData(result);
        setError('');
      })
      .catch((err) => {
        if (active) setError(err.message);
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, [page]);

  useEffect(() => {
    let active = true;
    creditService.orderHistory(1, 20)
      .then((result) => { if (active) setOrders(result.orders ?? []); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setOrderLoading(false); });
    return () => { active = false; };
  }, []);

  const goToPage = (nextPage) => {
    setLoading(true);
    setPage(nextPage);
  };

  const items = filter === 'all'
    ? data.items
    : data.items.filter((item) => item.type === filter);

  return (
    <div className="page-shell credit-history-page">
      <Link to="/premium" className="back-link">
        <Icon name="back" size={18} /> Quay lại gói Premium
      </Link>

      <section className="credit-summary-card">
        <div>
          <span className="credit-eyebrow"><Icon name="premium" size={14} /> SỐ DƯ LƯỢT PREMIUM</span>
          <h1>Số dư và lịch sử lượt</h1>
          <p>
            Lượt không có hạn sử dụng. Mỗi lần tạo hoặc nâng cấp plan Premium trừ 1 lượt;
            lượt được hoàn nếu plan Premium bị quản trị viên ẩn lần đầu.
          </p>
        </div>
        <div className="credit-summary-actions">
          <div className="credit-balance-box">
            <span>Số dư hiện tại</span>
            <strong>{loading ? '…' : `${data.balance} lượt`}</strong>
          </div>
          <Link to="/premium" className="btn btn-primary">
            <Icon name="plus" size={16} /> Mua thêm lượt
          </Link>
        </div>
      </section>

      <section className="credit-order-history" aria-labelledby="credit-order-history-title">
        <div className="credit-order-history-head">
          <h2 id="credit-order-history-title">Lịch sử đơn mua</h2>
        </div>
        {orderLoading ? (
          <LoadingStatus label="Đang tải đơn mua..." />
        ) : orders.length === 0 ? (
          <EmptyState title="Chưa có đơn mua" message="Đơn mua bạn tạo sẽ xuất hiện tại đây." />
        ) : (
          <div className="credit-order-list">
            {orders.map((order) => (
              <article className="credit-order-card" key={order.order_id}>
                <div>
                  <strong>Đơn #{order.order_id}</strong>
                  <span>{CREDIT_PACKAGE_LABELS[order.package] || order.package} · {formatVnd(order.amount)}</span>
                </div>
                <span className={`credit-order-status is-${order.status}`}>
                  {CREDIT_ORDER_STATUS_LABELS[order.status] || order.status}
                </span>
                <time>{formatDateTime(order.created_at)}</time>
                {order.status === 'pending' && (
                  <Link className="btn btn-primary btn-sm" to="/premium">Tiếp tục thanh toán</Link>
                )}
              </article>
            ))}
          </div>
        )}
      </section>

      {error && <div className="inline-error" role="alert">{error}</div>}

      <div className="credit-filter-row" role="tablist" aria-label="Lọc loại giao dịch lượt">
        <button
          type="button"
          role="tab"
          aria-selected={filter === 'all'}
          className={`chip ${filter === 'all' ? 'is-active' : ''}`}
          onClick={() => setFilter('all')}
        >
          Tất cả
        </button>
        {CREDIT_LEDGER_TYPES.map((type) => (
          <button
            key={type}
            type="button"
            role="tab"
            aria-selected={filter === type}
            className={`chip ${filter === type ? 'is-active' : ''}`}
            onClick={() => setFilter(type)}
          >
            {CREDIT_LEDGER_TYPE_LABELS[type]}
          </button>
        ))}
      </div>

      {loading ? (
        <LoadingStatus label="Đang tải lịch sử lượt..." />
      ) : items.length === 0 ? (
        <EmptyState
          title="Chưa có giao dịch lượt nào"
          message={filter === 'all'
            ? 'Mua lượt Premium hoặc tạo plan Premium để xem lịch sử biến động tại đây.'
            : 'Không có giao dịch nào khớp bộ lọc trên trang này.'}
          action={<Link to="/premium" className="btn btn-primary">Xem các gói lượt</Link>}
        />
      ) : (
        <>
          <div className="credit-table-wrap">
            <table className="credit-table">
              <thead>
                <tr>
                  <th>Thời gian</th>
                  <th>Loại giao dịch</th>
                  <th>Chi tiết</th>
                  <th>Biến động</th>
                  <th>Số dư sau</th>
                </tr>
              </thead>
              <tbody>
                {items.map((entry) => {
                  const isPositive = entry.delta > 0;
                  return (
                    <tr key={entry.id}>
                      <td className="credit-time">{formatDateTime(entry.created_at)}</td>
                      <td>
                        <span className={`credit-type-badge is-${entry.type}`}>
                          {CREDIT_LEDGER_TYPE_LABELS[entry.type] || entry.type}
                        </span>
                      </td>
                      <td className="credit-detail">{renderDescription(entry)}</td>
                      <td>
                        <strong className={`credit-delta ${isPositive ? 'is-plus' : 'is-minus'}`}>
                          {isPositive ? `+${entry.delta}` : entry.delta}
                        </strong>
                      </td>
                      <td><strong>{entry.balance_after} lượt</strong></td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {data.pagination.pages > 1 && (
            <nav className="comment-pagination" aria-label="Phân trang lịch sử lượt">
              <button
                type="button"
                className="btn btn-ghost btn-sm"
                disabled={page <= 1}
                onClick={() => goToPage(Math.max(1, page - 1))}
              >
                Trước
              </button>
              <span>Trang {page} / {data.pagination.pages}</span>
              <button
                type="button"
                className="btn btn-ghost btn-sm"
                disabled={page >= data.pagination.pages}
                onClick={() => goToPage(Math.min(data.pagination.pages, page + 1))}
              >
                Tiếp
              </button>
            </nav>
          )}
        </>
      )}
    </div>
  );
}
