import { useEffect, useState } from 'react';
import Icon from '../components/Icons';
import { achievementService } from '../services/achievementService';
import './Achievements.css';

const EVENT_LABELS = {
  plan_milestone: 'Plan đạt 100 lượt thích và 25 bình luận',
  location_milestone: 'Được duyệt thêm 10 địa điểm',
  credit_purchase: 'Mua lượt Premium',
  star_redemption: 'Đổi 10 sao lấy 1 lượt Premium',
};

export default function Achievements() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      setData(await achievementService.summary());
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { load(); }, []);

  const redeem = async () => {
    setBusy(true);
    setError('');
    setNotice('');
    try {
      const result = await achievementService.redeem();
      setNotice(`Đã đổi thành công. Bạn còn ${result.stars} sao.`);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  if (loading) return <div className="page-shell"><p>Đang tải thành tựu...</p></div>;

  const stars = data?.stars ?? 0;
  const progress = data?.progress ?? {};
  return (
    <div className="page-shell achievement-page">
      <header className="achievement-heading">
        <div>
          <span className="section-eyebrow">THÀNH TỰU CỦA TÔI</span>
          <h1>Tích sao khi đóng góp</h1>
          <p>Hoàn thành hoạt động cộng đồng để tích sao và đổi lượt Premium.</p>
        </div>
        <div className="achievement-star-total"><Icon name="premium" size={28} /><strong>{stars}</strong><span>sao</span></div>
      </header>
      {error && <div className="inline-error" role="alert">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}

      <section className="achievement-redeem">
        <div>
          <h2>Đổi thưởng</h2>
          <p>Dùng 10 sao để nhận 1 lượt Premium.</p>
        </div>
        <button type="button" className="btn btn-primary" disabled={busy || stars < 10} onClick={redeem}>
          {busy ? 'Đang đổi...' : 'Đổi 10 sao'}
        </button>
      </section>

      <section className="achievement-metrics">
        <article><strong>{progress.plan_milestones ?? 0}</strong><span>Plan đạt thành tựu</span></article>
        <article><strong>{data?.approved_location_count ?? 0}</strong><span>Địa điểm đã được duyệt</span></article>
        <article><strong>{progress.location_stars ?? 0}</strong><span>Sao từ địa điểm</span></article>
        <article><strong>{progress.purchase_stars ?? 0}</strong><span>Sao từ mua lượt</span></article>
      </section>

      <section className="achievement-guide">
        <h2>Cách kiếm sao</h2>
        <div className="achievement-guide-grid">
          <article>
            <strong>+1 sao / plan</strong>
            <p>Mỗi plan công khai của bạn đạt cùng lúc 100 lượt thích và 25 bình luận. Mỗi plan chỉ nhận sao một lần.</p>
          </article>
          <article>
            <strong>+1 sao / 10 địa điểm</strong>
            <p>Đề xuất địa điểm hợp lệ và được admin duyệt. Cứ đủ 10 địa điểm được duyệt, bạn nhận thêm 1 sao.</p>
          </article>
          <article>
            <strong>+1 sao / 1 lượt mua</strong>
            <p>Đơn mua Premium được xác nhận thành công: mua 1 lượt được 1 sao, 10 lượt được 10 sao.</p>
          </article>
        </div>
      </section>

      <section className="achievement-history">
        <h2>Lịch sử thành tựu</h2>
        {(data?.events ?? []).length === 0 ? (
          <p className="achievement-empty">Chưa có hoạt động thành tựu.</p>
        ) : (
          <div className="achievement-event-list">
            {data.events.map((event) => (
              <article key={event.reference_key}>
                <span className="achievement-event-icon"><Icon name="premium" size={18} /></span>
                <div><strong>{EVENT_LABELS[event.event_type] || event.event_type}</strong><small>{new Date(`${event.created_at}Z`).toLocaleString('vi-VN')}</small></div>
                <b className={event.stars_delta < 0 ? 'is-negative' : ''}>{event.stars_delta > 0 ? '+' : ''}{event.stars_delta} sao</b>
              </article>
            ))}
          </div>
        )}
      </section>
    </div>
  );
}
