import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { AffiliateSection, LoadingStatus, EmptyState, Pagination } from '../components';
import { API_ORIGIN } from '../services/apiConfig';
import { miniGameService } from '../services/miniGameService';

const DURATIONS = [
  ['', 'Tất cả'], ['under15', 'Dưới 15 phút'], ['15-30', '15 đến 30 phút'],
  ['30-60', '30 đến 60 phút'], ['over60', 'Trên 60 phút'],
];
const EQUIPMENT = [
  ['', 'Tất cả'], ['none', 'Không cần gì'], ['paper', 'Giấy bút'],
  ['cards', 'Bài, thẻ'], ['phone', 'Điện thoại'], ['ball', 'Bóng, đồ chơi'],
];
const SETTINGS = [
  ['', 'Tất cả'], ['car', 'Trên xe'], ['table', 'Quanh bàn ăn'],
  ['room', 'Trong phòng'], ['outdoor', 'Bãi biển, ngoài trời'],
];

const initial = { players: 5, duration: '', equipment: '', setting: '' };

export default function MiniGames() {
  const navigate = useNavigate();
  const [draftFilters, setDraftFilters] = useState(initial);
  const [appliedFilters, setAppliedFilters] = useState(initial);
  const [games, setGames] = useState([]);
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({ page: 1, per_page: 12, total: 0, pages: 0 });
  const [affiliates, setAffiliates] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const apiOrigin = API_ORIGIN;

  useEffect(() => {
    let alive = true;
    Promise.all([miniGameService.list({ ...appliedFilters, page, per_page: 12 }), miniGameService.affiliates()])
      .then(([result, ads]) => {
        if (alive) {
          setGames(result.games ?? []);
          setPagination(result.pagination ?? { page: 1, per_page: 12, total: 0, pages: 0 });
          setAffiliates(ads);
        }
      })
      .catch((err) => { if (alive) setError(err.message); })
      .finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; };
  }, [appliedFilters, page]);

  const setDraft = (key, value) => {
    setDraftFilters((prev) => ({ ...prev, [key]: value }));
  };
  const applyFilters = () => {
    setLoading(true);
    setPage(1);
    setAppliedFilters({ ...draftFilters });
  };
  const clearFilters = () => {
    setLoading(true);
    setPage(1);
    setDraftFilters(initial);
    setAppliedFilters(initial);
  };
  const pickRandom = async () => {
    try {
      const game = await miniGameService.random(appliedFilters);
      if (game) navigate(`/mini-games/${game.id}`);
      else setError('Không có mini game phù hợp với bộ lọc.');
    } catch (err) { setError(err.message); }
  };

  return (
    <div className="page-shell">
      <div className="page-heading">
        <div>
          <h2>Gợi ý mini game cho chuyến đi</h2>
          <p>Chọn số người và thời gian, mình gợi ý trò chơi hợp với nhóm bạn.</p>
        </div>
      </div>
      {error && <div className="inline-error">{error}</div>}

      <section className="game-filters">
        <div className="filter-row">
          <span className="filter-label">Số người chơi</span>
          <div className="stepper">
            <button type="button" aria-label="Giảm số người" onClick={() => setDraft('players', Math.max(1, draftFilters.players - 1))}>−</button>
            <strong>{draftFilters.players} người</strong>
            <button type="button" aria-label="Tăng số người" onClick={() => setDraft('players', draftFilters.players + 1)}>+</button>
          </div>
        </div>
        <ChipFilter label="Thời gian chơi" options={DURATIONS} value={draftFilters.duration} onChange={(v) => setDraft('duration', v)} />
        <ChipFilter label="Dụng cụ cần có" options={EQUIPMENT} value={draftFilters.equipment} onChange={(v) => setDraft('equipment', v)} />
        <ChipFilter label="Chơi ở đâu" options={SETTINGS} value={draftFilters.setting} onChange={(v) => setDraft('setting', v)} />
        <div className="filter-actions">
          <button type="button" className="btn btn-ghost btn-sm" onClick={clearFilters}>Xóa bộ lọc</button>
          <button type="button" className="btn btn-primary btn-sm" onClick={applyFilters}>Lọc</button>
          <button type="button" className="btn btn-primary btn-sm" onClick={pickRandom}><Icon name="game" size={16} /> Chọn ngẫu nhiên</button>
        </div>
      </section>

      <h3 className="game-count">{pagination.total} trò phù hợp</h3>
      {loading && <LoadingStatus label="Đang tải mini game..." />}
      {!loading && games.length === 0 && <EmptyState title="Không có trò phù hợp" message="Thử đổi bộ lọc hoặc xóa lọc." />}
      <div className="game-grid">
        {games.map((game) => {
          const coverUrl = game.cover_url
            ? (game.cover_url.startsWith('/') ? `${apiOrigin}${game.cover_url}` : game.cover_url)
            : '';
          return (
            <Link key={game.id} to={`/mini-games/${game.id}`} className="game-card">
              <div className="game-cover">
                {coverUrl ? <img src={coverUrl} alt="" loading="lazy" /> : <span>ẢNH</span>}
                <span className="game-badge">{(game.tags ?? []).find((t) => t.tag_type === 'equipment')?.value || '—'}</span>
              </div>

              {pagination.pages > 1 && (
                <Pagination pagination={{ ...pagination, pages: pagination.pages }} onChange={setPage} />
              )}
              <div className="game-body">
                <h3 className="game-name">{game.name}</h3>
                <p className="game-player-count">{game.min_players}–{game.max_players} người</p>
                <p>{game.description}</p>
                <div className="game-meta">
                  <span>{game.min_minutes}–{game.max_minutes} phút</span>
                </div>
                <span className="game-more">Xem luật chơi <Icon name="back" size={13} /></span>
              </div>
            </Link>
          );
        })}
      </div>

      <AffiliateSection affiliates={affiliates} />
    </div>
  );
}

function ChipFilter({ label, options, value, onChange }) {
  return (
    <div className="filter-row">
      <span className="filter-label">{label}</span>
      <div className="chip-row">
        {options.map(([key, text]) => (
          <button key={key} type="button" className={`chip ${value === key ? 'is-active' : ''}`} onClick={() => onChange(key)}>
            {text}
          </button>
        ))}
      </div>
    </div>
  );
}
