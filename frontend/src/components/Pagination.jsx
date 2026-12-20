import { useState } from 'react';
import { paginationItems } from '../utils/pagination';

export default function Pagination({ pagination, onChange }) {
  const totalPages = pagination?.pages ?? pagination?.total_pages ?? 0;
  const page = pagination?.page ?? 1;
  const [jumpState, setJumpState] = useState({ page, value: String(page) });
  const jumpPage = jumpState.page === page ? jumpState.value : String(page);

  if (totalPages < 2) return null;

  const goToPage = (target) => {
    const nextPage = Math.min(totalPages, Math.max(1, target));
    if (nextPage !== page) onChange(nextPage);
  };

  const submitJump = (event) => {
    event.preventDefault();
    const target = Number(jumpPage);
    if (Number.isInteger(target)) goToPage(target);
  };

  return (
    <nav className="pagination" aria-label="Phân trang">
      <button type="button" className="btn btn-ghost" disabled={page <= 1} onClick={() => goToPage(page - 1)}>Trước</button>
      <div className="pagination-pages">
        {paginationItems(page, totalPages).map((item, index) => item === '...'
          ? <span key={`ellipsis-${index}`} aria-hidden="true">…</span>
          : (
            <button
              type="button"
              key={item}
              className={item === page ? 'is-current' : ''}
              aria-current={item === page ? 'page' : undefined}
              onClick={() => goToPage(item)}
            >
              {item}
            </button>
          ))}
      </div>
      <button type="button" className="btn btn-ghost" disabled={page >= totalPages} onClick={() => goToPage(page + 1)}>Sau</button>
      <form className="pagination-jump" onSubmit={submitJump}>
        <label htmlFor="pagination-page">Trang</label>
        <input
          id="pagination-page"
          type="number"
          min="1"
          max={totalPages}
          value={jumpPage}
          onChange={(event) => setJumpState({ page, value: event.target.value })}
        />
        <button type="submit" className="btn btn-ghost">Đi</button>
      </form>
    </nav>
  );
}
