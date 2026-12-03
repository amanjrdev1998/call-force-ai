"use client";

export default function Pagination({
  currentPage,
  lastPage,
  total,
  onPage,
}: {
  currentPage: number;
  lastPage: number;
  total: number;
  onPage: (page: number) => void;
}) {
  return (
    <div className="pagination">
      <button
        className="btn small"
        disabled={currentPage <= 1}
        onClick={() => onPage(currentPage - 1)}
      >
        ← Prev
      </button>
      <span className="muted">
        Page {currentPage} of {lastPage} ({total} total)
      </span>
      <button
        className="btn small"
        disabled={currentPage >= lastPage}
        onClick={() => onPage(currentPage + 1)}
      >
        Next →
      </button>
    </div>
  );
}
