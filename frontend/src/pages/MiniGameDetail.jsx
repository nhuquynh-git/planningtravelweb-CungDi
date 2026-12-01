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

  return (
    <div className="page-shell detail-page">
      <button type="button" className="back-link" onClick={() => navigate('/mini-games')}>
        <Icon name="back" size={18} /> Quay lại danh sách
      </button>

      <div className="game-detail-head">
        <div className="game-detail-cover">ẢNH</div>
        <div className="game-detail-info">
          <h2>{game.name}</h2>
          <p>{game.description}</p>
          <div className="badge-row">
            <span className="badge badge-teal">{game.min_players}–{game.max_players} người</span>
            <span className="badge badge-teal">{game.min_minutes}–{game.max_minutes} phút</span>
            {equipment && <span className="badge">Dụng cụ: {equipment.value}</span>}
            {setting && <span className="badge">Địa điểm: {setting.value}</span>}
          </div>
        </div>
      </div>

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

      <section className="detail-section">
        <h3>Lưu ý</h3>
        <p className="page-hint">Chia nhóm rõ ràng, chuẩn bị dụng cụ phù hợp và giữ không gian an toàn cho mọi người.</p>
      </section>

      <AffiliateSection affiliates={affiliates} title="Quảng cáo liên quan" />
    </div>
  );
}
