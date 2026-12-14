export function getExpenseShareDisplayStatus(share) {
  const amountOwed = share?.amount_owed;
  const hasZeroAmount = amountOwed !== null
    && amountOwed !== undefined
    && Number(amountOwed) === 0;
  const hasCoverRelation = share?.status === 'covered'
    || share?.status === 'covers_other'
    || share?.covered_by_share_id !== null
    && share?.covered_by_share_id !== undefined;

  return hasZeroAmount && !hasCoverRelation && share.status !== 'waived'
    ? 'waived'
    : share.status;
}
