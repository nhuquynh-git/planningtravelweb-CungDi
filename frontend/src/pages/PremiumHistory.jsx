import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Icon from '../components/Icons';
import { LoadingStatus } from '../components';
import { creditService } from '../services/creditService';
import {
  CREDIT_LEDGER_TYPE_LABELS,
  CREDIT_ORDER_STATUS_LABELS,
  CREDIT_PACKAGE_LABELS,
  formatDateTime,
  formatVnd,
} from '../constants/labels';
import './Premium.css';

const statusTone = (status) => {
  if (status === 'success') return 'is-success';
  if (status === 'pending') return 'is-pending';
  if (status === 'refunded') return 'is-refunded';
  return 'is-failed';
};

export default function PremiumHistory() {
  const [data, setData] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    creditService.history(page)
      .then((result) => { if (active) setData(result); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [page]);

  if (loading && !data) return <div className="page-shell"><LoadingStatus label="Đang tải lịch sử..." /></div>;

  const orders = data?.orders ?? [];
  const ledger = data?.ledger ?? [];
  const pagination = data?.pagination;

  return (
    <div className="page-shell premium-history">
      <div className="premium-history-head">
        <div>
          <h1>Lịch sử mua và dùng lượt</h1>
          <p>Đơn mua lượt, trạng thái thanh toán và sổ cái lượt Premium của bạn.</p>
        </div>
        <Link className="btn btn-ghost" to="/premium">
          <Icon name="premium" size={15} /> Về trang Premium
        </Link>
      </div>

      {error && <div className="inline-error premium-feedback">{error}</div>}

      <section className="premium-section">
        <h2>Đơn mua lượt</h2>
        {orders.length === 0 ? (
          <p className="premium-history-empty">Bạn chưa có đơn mua lượt nào.</p>
        ) : (
          <div className="premium-compare-wrap">
            <table className="premium-compare premium-history-table">
              <thead>
                <tr>
                  <th>Mã đơn</th>
                  <th>Gói</th>
                  <th>Số tiền</th>
                  <th>Trạng thái</th>
                  <th>Tạo lúc</th>
                  <th>Thanh toán lúc</th>
                </tr>
              </thead>
              <tbody>
                {orders.map((order) => (
                  <tr key={order.order_id}>
                    <td>
                      <strong>#{order.order_id}</strong>
                      <small className="premium-history-code">{order.transaction_ref}</small>
                    </td>
                    <td>{CREDIT_PACKAGE_LABELS[order.package] ?? order.package}</td>
                    <td>{formatVnd(order.amount)}</td>
                    <td>
                      <span className={`premium-history-status ${statusTone(order.status)}`}>
                        {CREDIT_ORDER_STATUS_LABELS[order.status] ?? order.status}
                      </span>
                    </td>
                    <td>{formatDateTime(order.created_at)}</td>
                    <td>{formatDateTime(order.paid_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {pagination && pagination.total_pages > 1 && (
          <div className="premium-history-pager">
            <button type="button" className="btn btn-ghost" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>
              Trang trước
            </button>
            <span>Trang {pagination.page} / {pagination.total_pages}</span>
            <button
              type="button"
              className="btn btn-ghost"
              disabled={page >= pagination.total_pages}
              onClick={() => setPage((value) => value + 1)}
            >
              Trang sau
            </button>
          </div>
        )}
      </section>

      <section className="premium-section">
        <h2>Sổ cái lượt Premium</h2>
        {ledger.length === 0 ? (
          <p className="premium-history-empty">Chưa có giao dịch lượt nào.</p>
        ) : (
          <div className="premium-compare-wrap">
            <table className="premium-compare premium-history-table">
              <thead>
                <tr>
                  <th>Loại</th>
                  <th>Thay đổi</th>
                  <th>Số dư sau</th>
                  <th>Plan</th>
                  <th>Thời điểm</th>
                </tr>
              </thead>
              <tbody>
                {ledger.map((row) => (
                  <tr key={row.id}>
                    <td>{CREDIT_LEDGER_TYPE_LABELS[row.type] ?? row.type}</td>
                    <td className={row.delta >= 0 ? 'premium-history-plus' : 'premium-history-minus'}>
                      {row.delta > 0 ? `+${row.delta}` : row.delta}
                    </td>
                    <td>{row.balance_after}</td>
                    <td>
                      {row.plan_id ? (
                        <Link to={`/plans/${row.plan_id}`}>{row.plan_title || `Plan #${row.plan_id}`}</Link>
                      ) : '—'}
                    </td>
                    <td>{formatDateTime(row.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
