const STORAGE_KEY = 'travelplanner.recentLocationSearches';
const LIMIT = 3;

export function getRecentLocationSearches() {
  try {
    const value = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
    return Array.isArray(value) ? value.filter((name) => typeof name === 'string').slice(0, LIMIT) : [];
  } catch {
    return [];
  }
}

export function rememberLocationSearch(name) {
  const cleaned = String(name || '').trim();
  if (!cleaned) return getRecentLocationSearches();

  const next = [cleaned, ...getRecentLocationSearches().filter((item) => item.toLocaleLowerCase() !== cleaned.toLocaleLowerCase())]
    .slice(0, LIMIT);

  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
  } catch {
    // The search still works when browser storage is unavailable.
  }
  return next;
}
