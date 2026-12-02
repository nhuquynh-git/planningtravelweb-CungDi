export function getPlanDurationDays(plan) {
  const duration = Number(plan.duration_days);
  if (Number.isFinite(duration) && duration > 0) return duration;

  if (!plan.start_date || !plan.end_date) return null;
  const start = Date.parse(`${plan.start_date}T00:00:00Z`);
  const end = Date.parse(`${plan.end_date}T00:00:00Z`);
  if (!Number.isFinite(start) || !Number.isFinite(end) || end < start) return null;

  return Math.round((end - start) / 86400000) + 1;
}
