import { formatVnd } from '../constants/labels';

export default function AffiliateSection({ affiliates, title = 'Quảng cáo' }) {
  return (
    <section className="affiliate-section">
      <div className="affiliate-head">
        <h3>{title}</h3>
        <small>Quảng cáo — hiển thị cho cả khách</small>
      </div>
      {affiliates.length === 0 ? (
        <p className="page-hint">Chưa có liên kết affiliate.</p>
      ) : (
        <div className="affiliate-grid">
          {affiliates.map((item) => (
            <article key={item.id} className="affiliate-card">
              <div className="affiliate-cover">ẢNH</div>
              <div className="affiliate-body">
                <strong>{item.title}</strong>
                <small>{formatVnd(item.price)}</small>
                <a className="btn btn-sm btn-primary" href={item.url} target="_blank" rel="noopener noreferrer">Mua ngay</a>
              </div>
            </article>
          ))}
        </div>
      )}
    </section>
  );
}
