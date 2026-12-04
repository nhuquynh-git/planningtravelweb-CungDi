import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import Icon from '../components/Icons';
import { AffiliateSection, LoadingStatus } from '../components';
import { miniGameService } from '../services/miniGameService';

export default function MiniGameDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let alive = true;
    miniGameService.detail(id)
      .then((res) => { if (alive) setData(res); })
      .catch((err) => { if (alive) setError(err.message); });
    return () => { alive = false; };
  }, [id]);

  if (error) return <div className="page-shell"><div className="inline-error">{error}</div></div>;
  if (!data) return <div className="page-shell"><LoadingStatus label="Đang tải mini game..." /></div>;

  const { game, tags, rules, rule_steps: steps, affiliates } = data;
  const equipment = tags.find((t) => t.tag_type === 'equipment');
  const setting = tags.find((t) => t.tag_type === 'setting');
  const apiOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');
  const coverUrl = game.cover_url
    ? (game.cover_url.startsWith('/') ? `${apiOrigin}${game.cover_url}` : game.cover_url)
    : '';

  return (
    <div className="page-shell detail-page">
      <button type="button" className="back-link" onClick={() => navigate('/mini-games')}>
        <Icon name="back" size={18} /> Quay lại danh sách
      </button>

      <div className="game-detail-head">
        <div className="game-detail-cover">{coverUrl ? <img src={coverUrl} alt={`Ảnh ${game.name}`} /> : 'ẢNH'}</div>
        <div className="game-detail-info">
          <h2>{game.name}</h2>
          <p>{game.description}</p>
          <div className="game-detail-facts">
            <div><small>Số người chơi</small><strong>{game.min_players} đến {game.max_players} người</strong></div>
            <div><small>Thời gian mỗi ván</small><strong>{game.min_minutes} đến {game.max_minutes} phút</strong></div>
            {equipment && <div><small>Dụng cụ</small><strong>{equipment.value}</strong></div>}
            {setting && <div><small>Chơi ở đâu</small><strong>{setting.value}</strong></div>}
          </div>
        </div>
      </div>

      <div className="game-detail-layout">
        <div className="game-detail-main">
          <section className="detail-section">
            <h3>Luật chơi</h3>
            <div className="rules-list">
              {steps.length > 0 ? steps.map((step, index) => (
                <article key={index} className="rule-item">
                  <span className="rule-index">{index + 1}</span>
                  <div><strong>{step.title || `Bước ${index + 1}`}</strong><p>{step.content}</p></div>
                </article>
              )) : (
                <article className="rule-item">
                  <span className="rule-index">1</span>
                  <div><strong>Cách chơi</strong><p>{rules || 'Chưa có luật chơi.'}</p></div>
                </article>
              )}
            </div>
          </section>
          <section className="game-tips">
            <h3>Mẹo để chơi vui hơn</h3>
            <p>Thống nhất luật chơi trước khi bắt đầu, chia nhóm phù hợp và ưu tiên không gian an toàn cho mọi người.</p>
          </section>
        </div>
        <aside className="game-detail-sidebar">
          <section className="detail-section">
            <h3>Gợi ý tổ chức</h3>
            <div className="rule-item">
              <span className="rule-index"><Icon name="users" size={14} /></span>
              <div><strong>Chia nhóm phù hợp</strong><p>Chọn số người trong khoảng {game.min_players}–{game.max_players} để mọi người đều có lượt tham gia.</p></div>
            </div>
          </section>
          <AffiliateSection affiliates={affiliates} title="Quảng cáo liên quan" />
        </aside>
      </div>
    </div>
  );
}
