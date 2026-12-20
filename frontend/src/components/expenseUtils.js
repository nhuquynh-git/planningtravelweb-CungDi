export function getExpenseShareDisplayStatus(share, item = null) {
  const amountOwed = share?.amount_owed;
  const hasZeroAmount = amountOwed !== null
    && amountOwed !== undefined
    && Number(amountOwed) === 0;
  const hasCoverRelation = share?.status === 'covered'
    || share?.status === 'covers_other'
    || share?.covered_by_share_id !== null
    && share?.covered_by_share_id !== undefined;

  if (item && Number(item.actual_cost) === 0) {
    return 'waived';
  }
  return hasZeroAmount && !hasCoverRelation && share.status !== 'waived'
    ? 'waived'
    : share.status;
}

export function hasExpenseTotalMismatch(item) {
  return item?.actual_cost !== null
    && item?.actual_cost !== undefined
    && Number(item.actual_cost) !== Number(item?.total_owed ?? 0);
}
