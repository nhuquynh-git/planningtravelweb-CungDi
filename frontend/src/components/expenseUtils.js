export function getExpenseShareDisplayStatus(share) {
  return share?.status || 'unpaid';
}

export function hasExpenseTotalMismatch(item) {
  return item?.actual_cost !== null
    && item?.actual_cost !== undefined
    && Number(item.actual_cost) !== Number(item?.total_owed ?? 0);
}
