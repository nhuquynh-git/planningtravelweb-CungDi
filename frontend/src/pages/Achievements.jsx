import { useEffect, useState } from 'react';
import Icon from '../components/Icons';
import { achievementService } from '../services/achievementService';
import './Achievements.css';

const EVENT_LABELS = {
  plan_milestone: 'Plan đạt 100 lượt thích và 25 bình luận',
  location_milestone: 'Được duyệt thêm 10 địa điểm',
  credit_purchase: 'Mua lượt Premium',
  star_redemption: 'Đổi sao lấy lượt Premium (trước đây)',
  credit_milestone: 'Đạt mốc sao, nhận 1 lượt Premium',
  star_conversion: 'Khôi phục sao thành tựu đã đổi trước đây',
};

export default function Achievements() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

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

  if (loading) return <div className="page-shell"><p>Đang tải thành tựu...</p></div>;

  const stars = data?.stars ?? 0;
  const progress = data?.progress ?? {};
  const nextMilestone = (Math.floor(stars / 10) + 1) * 10;
  return (
    <div className="page-shell achievement-page">
      <header className="achievement-heading">
        <div>
          <span className="section-eyebrow">THÀNH TỰU CỦA TÔI</span>
          <h1>Tích sao khi đóng góp</h1>
          <p>Sao thành tựu là điểm uy tín tích lũy của bạn và không bị trừ.</p>
        </div>
        <div className="achievement-star-total"><Icon name="premium" size={28} /><strong>{stars}</strong><span>sao</span></div>
      </header>
      {error && <div className="inline-error" role="alert">{error}</div>}

      <section className="achievement-reward">
        <div>
          <h2>Thưởng tự động theo mốc</h2>
          <p>
            Bạn đã nhận {progress.credit_milestones ?? 0} lượt Premium từ thành tựu.
            Còn {nextMilestone - stars} sao đến mốc {nextMilestone}; đủ mỗi 10 sao sẽ tự động cộng 1 lượt.
          </p>
        </div>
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
                <div>
                  <strong>{event.event_type === 'credit_milestone'
                    ? `Đạt mốc ${Number(event.metadata?.milestone ?? 0) * 10} sao, nhận 1 lượt Premium`
                    : EVENT_LABELS[event.event_type] || event.event_type}</strong>
                  <small>{new Date(`${event.created_at}Z`).toLocaleString('vi-VN')}</small>
                </div>
                <b className={event.stars_delta < 0 ? 'is-negative' : ''}>
                  {event.event_type === 'credit_milestone'
                    ? '+1 lượt'
                    : `${event.stars_delta > 0 ? '+' : ''}${event.stars_delta} sao`}
                </b>
              </article>
            ))}
          </div>
        )}
      </section>
    </div>
  );
}
