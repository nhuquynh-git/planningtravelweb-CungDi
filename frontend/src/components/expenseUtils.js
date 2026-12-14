export function getExpenseShareDisplayStatus(share) {
  const amountOwed = share?.amount_owed;
  const hasZeroAmount = amountOwed !== null
    && amountOwed !== undefined
    && Number(amountOwed) === 0;

  return hasZeroAmount && share.status !== 'waived' ? 'waived' : share.status;
}
