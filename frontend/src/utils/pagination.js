export function paginationItems(page, totalPages, windowSize = 5) {
  if (totalPages <= 0) return [];
  const pageNumbers = new Set([1, totalPages]);
  const start = Math.max(1, page - windowSize);
  const end = Math.min(totalPages, page + windowSize);
  for (let current = start; current <= end; current += 1) pageNumbers.add(current);

  const sorted = [...pageNumbers].sort((a, b) => a - b);
  const items = [];
  sorted.forEach((current, index) => {
    if (index > 0 && current - sorted[index - 1] > 1) items.push('...');
    items.push(current);
  });
  return items;
}
