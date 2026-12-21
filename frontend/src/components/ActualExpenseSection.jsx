import { useCallback, useEffect, useMemo, useState } from 'react';
import Icon from './Icons';
import { EmptyState, LoadingStatus, Modal } from './index';
import { planService } from '../services/planService';
import { EXPENSE_SHARE_STATUSES } from '../constants/enums';
import {
  EXPENSE_SHARE_LEGEND_ORDER,
  EXPENSE_SHARE_STATUS_LABELS,
  MEMBER_ROLE_LABELS,
  formatVnd,
} from '../constants/labels';
import { getExpenseShareDisplayStatus, hasExpenseTotalMismatch } from './expenseUtils';
import './ActualExpenseSection.css';

const AVATAR_TONES = ['amber', 'sky', 'violet', 'emerald', 'orange', 'teal'];

/** Validate số nguyên không âm VND phía client (bổ trợ; backend vẫn kiểm tra chặt). */
function parseNonNegativeInput(raw, { allowEmpty = false, label = 'Số tiền' } = {}) {
  const trimmed = String(raw ?? '').trim();
  if (trimmed === '') {
    if (allowEmpty) return { ok: true, value: null };
    return { ok: false, error: `${label} là bắt buộc.` };
  }
  if (trimmed.startsWith('-')) {
    return { ok: false, error: `${label} không được là số âm.` };
  }
  if (!/^\d+$/.test(trimmed)) {
    return { ok: false, error: `${label} phải là số nguyên không âm (VND).` };
  }
  const num = Number(trimmed);
  if (!Number.isSafeInteger(num) || num < 0) {
    return { ok: false, error: `${label} vượt quá giới hạn cho phép.` };
  }
  return { ok: true, value: num };
}

function formatCellAmount(share) {
  if (!share) return '—';
  switch (share.status) {
    case 'waived':
    case 'covered':
      return formatVnd(0);
    case 'covers_other':
    case 'advanced':
    case 'short':
      return formatVnd(share.amount_paid ?? 0);
    case 'paid':
      return formatVnd(share.amount_owed ?? 0);
    case 'unpaid':
    default:
      return share.amount_owed === null || share.amount_owed === undefined
        ? '—'
        : formatVnd(share.amount_owed);
  }
}

function formatStatusPill(share) {
  if (!share) return '';
  const status = getExpenseShareDisplayStatus(share);
  if (status === 'short' && Number(share.outstanding || 0) > 0) {
    return `${EXPENSE_SHARE_STATUS_LABELS.short} ${formatVnd(share.outstanding)}`;
  }
  return EXPENSE_SHARE_STATUS_LABELS[status] || status;
}

export default function ActualExpenseSection({ planId, reloadKey = 0, onChanged, tabSwitcher = null }) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editingCell, setEditingCell] = useState(null);
  const [editingItem, setEditingItem] = useState(null);
  const [creatingCustom, setCreatingCustom] = useState(false);

  const load = useCallback(async ({ silent = false } = {}) => {
    if (!silent) setLoading(true);
    try {
      const result = await planService.actualExpenses(planId);
      setData(result);
      setError('');
    } catch (err) {
      setError(err.message || 'Không thể tải bảng chi phí thực tế.');
    } finally {
      if (!silent) setLoading(false);
    }
  }, [planId]);

  useEffect(() => {
    load({ silent: data !== null });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [planId, reloadKey]);

  const members = useMemo(() => data?.members ?? [], [data]);
  const items = useMemo(() => data?.items ?? [], [data]);
  const shares = useMemo(() => data?.shares ?? [], [data]);
  const summary = data?.summary;
  const isLeader = Boolean(data?.can_edit);

  const memberById = useMemo(() => {
    const map = new Map();
    members.forEach((m) => map.set(m.id, m));
    return map;
  }, [members]);

  const shareByKey = useMemo(() => {
    const map = new Map();
    shares.forEach((s) => map.set(`${s.plan_member_id}:${s.location_item_id}`, s));
    return map;
  }, [shares]);

  const shareById = useMemo(() => {
    const map = new Map();
    shares.forEach((s) => map.set(s.id, s));
    return map;
  }, [shares]);

  const memberSummaryById = useMemo(() => {
    const map = new Map();
    (data?.member_summaries ?? []).forEach((ms) => map.set(ms.plan_member_id, ms));
    return map;
  }, [data]);

  const handleUpdated = (nextData) => {
    setData(nextData);
    setError('');
    onChanged?.();
  };

  if (loading && !data) {
    return (
      <div className="actual-expense-panel">
        {tabSwitcher && <div className="actual-expense-toolbar">{tabSwitcher}</div>}
        <LoadingStatus label="Đang tải bảng chi phí thực tế..." />
      </div>
    );
  }

  if (error && !data) {
    return (
      <div className="actual-expense-panel">
        {tabSwitcher && <div className="actual-expense-toolbar">{tabSwitcher}</div>}
        <div className="actual-expense-error-box">
          <div className="inline-error">{error}</div>
          <button type="button" className="btn btn-ghost btn-sm" onClick={() => load()}>
            Thử lại
          </button>
        </div>
      </div>
    );
  }

  if (!data) return null;

  if (items.length === 0) {
    return (
      <div className="actual-expense-panel">
        {tabSwitcher && <div className="actual-expense-toolbar">{tabSwitcher}</div>}
        <EmptyState
          title="Chưa có địa điểm trong lịch trình"
          message="Hãy thêm địa điểm vào các route để bảng chi phí thực tế tự động khởi tạo cho các thành viên."
        />
      </div>
    );
  }

  const collectedPercent = summary && summary.total_owed > 0
    ? Math.min(100, Math.round((summary.collected / summary.total_owed) * 100))
    : 0;

  return (
    <div className="actual-expense-panel">
      <div className="actual-expense-toolbar">
        {tabSwitcher && <div className="actual-expense-tabs">{tabSwitcher}</div>}
        <div className="actual-expense-toolbar-right">
          <div className="actual-expense-legend" aria-label="Chú giải trạng thái đóng tiền">
            {EXPENSE_SHARE_LEGEND_ORDER.map((status) => (
              <span key={status} className={`expense-pill status-${status}`}>
                {EXPENSE_SHARE_STATUS_LABELS[status]}
              </span>
            ))}
          </div>
          <div className="actual-expense-mode-hint">
            {isLeader ? (
              <>
                <span>Bấm vào ô để đổi trạng thái</span>
                <button type="button" className="btn btn-primary btn-sm" onClick={() => setCreatingCustom(true)}>
                  <Icon name="plus" size={14} /> Thêm cột
                </button>
              </>
            ) : (
              <span className="actual-expense-readonly-badge">
                <Icon name="eye" size={14} /> Chế độ chỉ xem
              </span>
            )}
          </div>
        </div>
      </div>

      {error && <div className="inline-error" role="alert">{error}</div>}

      <div className="actual-expense-table-wrap">
        <table className="actual-expense-table">
          <thead>
            <tr>
              <th scope="col" className="col-member-head">Thành viên</th>
              {items.map((item) => (
                <th
                  scope="col"
                  key={item.id}
                  className="col-item-head"
                  onContextMenu={(event) => {
                    if (!isLeader) return;
                    event.preventDefault();
                    setCreatingCustom(true);
                  }}
                >
                  <div className="col-item-head-inner">
                    <span
                      className="col-item-title"
                      title={item.route_name ? `${item.location_name} (${item.route_name})` : item.location_name}
                    >
                      {item.location_name}
                    </span>
                    {isLeader && (
                      <button
                        type="button"
                        className="col-item-action"
                        onClick={() => setEditingItem(item)}
                        title={`Sửa tổng thực tế hoặc chia tiền cho ${item.location_name}`}
                      >
                        Chia tiền
                      </button>
                    )}
                  </div>
                </th>
              ))}
              <th scope="col" className="col-total-head">Đã chi</th>
              <th scope="col" className="col-balance-head">Còn thiếu/dư</th>
            </tr>
          </thead>

          <tbody>
            {members.map((member, index) => {
              const ms = memberSummaryById.get(member.id) || {
                paid: 0, owed: 0, outstanding: 0, refund_due: 0, net_balance: 0,
              };
              const isFormer = member.status !== 'active';
              const tone = AVATAR_TONES[index % AVATAR_TONES.length];
              const initial = (member.name || member.username || '?').trim().slice(0, 1).toUpperCase();

              return (
                <tr key={member.id} className={isFormer ? 'is-former-member' : ''}>
                  <th scope="row" className="col-member-cell">
                    <div className="member-identity">
                      <span className={`member-avatar tone-${tone}`} aria-hidden="true">{initial}</span>
                      <div className="member-identity-text">
                        <div className="member-name-row">
                          <strong>{member.name}</strong>
                          {isFormer && <span className="member-left-badge">Đã rời nhóm</span>}
                        </div>
                        <small>{MEMBER_ROLE_LABELS[member.role] || member.role}</small>
                      </div>
                    </div>
                  </th>

                  {items.map((item) => {
                    const share = shareByKey.get(`${member.id}:${item.id}`);
                    if (!share) {
                      return <td key={item.id} className="col-share-cell is-empty">—</td>;
                    }

                    const amountText = formatCellAmount(share);
                    const pillText = formatStatusPill(share);
                    const displayStatus = getExpenseShareDisplayStatus(share);
                    const isUnentered = share.status === 'unpaid' && share.amount_owed === null;
                    const canEditCell = isLeader && !isFormer && share.can_edit !== false;

                    let tooltip = '';
                    if (isUnentered) {
                      tooltip = 'Chưa nhập số tiền phải đóng';
                    }
                    if (share.status === 'covered' && share.covered_by_share_id) {
                      const parentShare = shareById.get(share.covered_by_share_id);
                      const payer = parentShare ? memberById.get(parentShare.plan_member_id) : null;
                      tooltip = `Được bao bởi ${payer?.name || 'thành viên khác'} (phần ${formatVnd(share.amount_owed ?? 0)})`;
                    } else if (share.status === 'covers_other' && share.covered_share_ids?.length > 0) {
                      const names = share.covered_share_ids
                        .map((cid) => memberById.get(shareById.get(cid)?.plan_member_id)?.name)
                        .filter(Boolean);
                      tooltip = `Phần mình ${formatVnd(share.amount_owed ?? 0)} · Bao: ${names.join(', ')}`;
                    } else if (share.status === 'advanced' && share.refund_due > 0) {
                      tooltip = `Phần mình ${formatVnd(share.amount_owed ?? 0)} · Được hoàn ${formatVnd(share.refund_due)}`;
                    }
                    if (isFormer) {
                      tooltip = tooltip
                        ? `${tooltip} · Thành viên đã rời nhóm (giữ nguyên số liệu lịch sử)`
                        : 'Thành viên đã rời nhóm — giữ nguyên số liệu lịch sử';
                    }

                    const cellInner = (
                      <>
                        <span className={`expense-cell-amount ${isUnentered ? 'is-unentered' : ''}`}>
                          {amountText}
                        </span>
                        <span className={`expense-pill status-${displayStatus}`}>
                          {pillText}
                        </span>
                      </>
                    );

                    return (
                      <td key={item.id} className="col-share-cell">
                        {canEditCell ? (
                          <button
                            type="button"
                            className="expense-cell-btn"
                            title={tooltip || `Sửa chi phí của ${member.name} tại ${item.location_name}`}
                            aria-label={`Sửa chi phí của ${member.name} tại ${item.location_name}: ${amountText}, ${pillText}`}
                            onClick={() => setEditingCell({ share, member, item })}
                          >
                            {cellInner}
                          </button>
                        ) : (
                          <div className={`expense-cell-static ${isFormer ? 'is-locked' : ''}`} title={tooltip || undefined}>
                            {cellInner}
                          </div>
                        )}
                      </td>
                    );
                  })}

                  <td className="col-total-cell">
                    <strong>{formatVnd(ms.paid)}</strong>
                  </td>

                  <td className="col-balance-cell">
                    {ms.outstanding > 0 && ms.refund_due > 0 ? (
                      <div className="balance-stack">
                        <strong className={ms.net_balance >= 0 ? 'is-credit' : 'is-owing'}>
                          {ms.net_balance >= 0
                            ? `+${formatVnd(ms.net_balance)}`
                            : `-${formatVnd(Math.abs(ms.net_balance))}`}
                        </strong>
                        <small>Thiếu {formatVnd(ms.outstanding)} · Được hoàn {formatVnd(ms.refund_due)}</small>
                      </div>
                    ) : ms.outstanding > 0 ? (
                      <div className="balance-stack">
                        <strong className="is-owing">{formatVnd(ms.outstanding)}</strong>
                        <small>Còn thiếu</small>
                      </div>
                    ) : ms.refund_due > 0 ? (
                      <div className="balance-stack">
                        <strong className="is-credit">+{formatVnd(ms.refund_due)}</strong>
                        <small>Được hoàn</small>
                      </div>
                    ) : (
                      <strong className="is-settled">{formatVnd(0)}</strong>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>

          <tfoot>
            <tr>
              <th scope="row" className="col-member-cell">Tổng thực tế</th>
              {items.map((item) => (
                <td key={item.id} className="col-foot-item">
                  <div className="foot-item-stack">
                    <span>{item.actual_cost !== null ? formatVnd(item.actual_cost) : '—'}</span>
                    {hasExpenseTotalMismatch(item) && (
                      <small className="foot-item-warning" role="alert">
                        Tổng ô {formatVnd(item.total_owed)} khác tổng thực tế
                      </small>
                    )}
                  </div>
                </td>
              ))}
              <td className="col-total-cell">
                <strong>{formatVnd(summary?.total_paid_raw ?? 0)}</strong>
              </td>
              <td className="col-balance-cell">
                <span>{formatVnd(summary?.outstanding ?? 0)}</span>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>

      {summary && (
        <div className="actual-expense-summary-cards" aria-label="Tổng hợp chi phí thực tế">
          <article className="expense-summary-card">
            <span>Tổng thực tế</span>
            <strong>{formatVnd(summary.actual_total_cost)}</strong>
            {summary.estimated_group_total_cost > 0 && (
              <small>Dự tính cả nhóm ({summary.active_member_count} người): {formatVnd(summary.estimated_group_total_cost)}</small>
            )}
          </article>

          <article className="expense-summary-card is-collected">
            <span>Đã thu</span>
            <strong>{formatVnd(summary.collected)}</strong>
            <div className="expense-progress" role="progressbar" aria-valuenow={collectedPercent} aria-valuemin={0} aria-valuemax={100} aria-label="Tỷ lệ đã thu">
              <div className="expense-progress-bar" style={{ width: `${collectedPercent}%` }} />
            </div>
            <small>
              {summary.total_owed > 0
                ? `${collectedPercent}% trên tổng phân bổ ${formatVnd(summary.total_owed)}`
                : 'Chưa nhập phần đóng của thành viên'}
            </small>
          </article>

          <article className="expense-summary-card is-outstanding">
            <span>Còn thiếu</span>
            <strong className={summary.outstanding > 0 ? 'is-owing' : 'is-settled'}>
              {formatVnd(summary.outstanding)}
            </strong>
            {summary.refund_due_total > 0 ? (
              <small className="is-credit">Cần hoàn ứng trước: {formatVnd(summary.refund_due_total)}</small>
            ) : (
              <small>
                {summary.outstanding > 0
                  ? 'Tính từ các ô Chưa đóng và Thiếu'
                  : 'Các khoản phân bổ đã được đóng đủ'}
              </small>
            )}
          </article>
        </div>
      )}

      {isLeader && editingCell && (
        <ShareEditorModal
          planId={planId}
          share={editingCell.share}
          member={editingCell.member}
          item={editingCell.item}
          siblingShares={shares.filter((s) => s.location_item_id === editingCell.item.id)}
          memberById={memberById}
          onClose={() => setEditingCell(null)}
          onSaved={(nextData) => {
            setEditingCell(null);
            handleUpdated(nextData);
          }}
        />
      )}

      {isLeader && editingItem && (
        <ItemActualCostModal
          planId={planId}
          item={editingItem}
          activeMemberCount={summary?.active_member_count ?? 1}
          onClose={() => setEditingItem(null)}
          onSaved={(nextData) => {
            setEditingItem(null);
            handleUpdated(nextData);
          }}
        />
      )}

      {isLeader && creatingCustom && (
        <CustomExpenseModal
          planId={planId}
          activeMemberCount={summary?.active_member_count ?? 1}
          onClose={() => setCreatingCustom(false)}
          onSaved={(nextData) => {
            setCreatingCustom(false);
            handleUpdated(nextData);
          }}
        />
      )}
    </div>
  );
}

function ShareEditorModal({ planId, share, member, item, siblingShares, memberById, onClose, onSaved }) {
  const [status, setStatus] = useState(share.status);
  const [amountOwed, setAmountOwed] = useState(
    share.amount_owed === null || share.amount_owed === undefined ? '' : String(share.amount_owed),
  );
  const [amountPaid, setAmountPaid] = useState(String(share.amount_paid ?? 0));
  const [coveredShareIds, setCoveredShareIds] = useState(share.covered_share_ids ?? []);
  const [coveredByShareId, setCoveredByShareId] = useState(
    share.covered_by_share_id ? String(share.covered_by_share_id) : '',
  );
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');

  const otherShares = useMemo(
    () => siblingShares.filter((s) => s.id !== share.id),
    [siblingShares, share.id],
  );

  // Các thành viên đang hoạt động có thể được bao (không chọn người đã rời, waived hoặc covers_other).
  const coverableShares = useMemo(
    () => otherShares.filter((s) => (
      memberById.get(s.plan_member_id)?.status === 'active'
      && s.status !== 'waived'
      && s.status !== 'covers_other'
    )),
    [otherShares, memberById],
  );

  // Các thành viên đang hoạt động có thể làm người bao (không chọn người đã rời, waived hoặc covered).
  const payerCandidates = useMemo(
    () => otherShares.filter((s) => (
      memberById.get(s.plan_member_id)?.status === 'active'
      && s.status !== 'waived'
      && s.status !== 'covered'
    )),
    [otherShares, memberById],
  );

  const toggleCoveredId = (targetId) => {
    setCoveredShareIds((prev) => (
      prev.includes(targetId) ? prev.filter((id) => id !== targetId) : [...prev, targetId]
    ));
  };

  const handleStatusChange = (nextStatus) => {
    setStatus(nextStatus);
    setFormError('');
    if (nextStatus === 'waived') {
      setAmountOwed('0');
      setAmountPaid('0');
    } else if (nextStatus === 'unpaid' || nextStatus === 'covered') {
      setAmountPaid('0');
    } else if (nextStatus === 'paid') {
      setAmountPaid(amountOwed || '0');
    } else if (nextStatus === 'advanced') {
      const currentPaid = /^\d+$/.test(amountPaid.trim()) ? Number(amountPaid.trim()) : 0;
      const currentOwed = /^\d+$/.test(amountOwed.trim()) ? Number(amountOwed.trim()) : 0;
      if (currentPaid < currentOwed) {
        setAmountPaid(String(currentOwed));
      }
    }
  };

  const owedNum = /^\d+$/.test(amountOwed.trim()) ? Number(amountOwed.trim()) : null;
  const paidNum = /^\d+$/.test(amountPaid.trim()) ? Number(amountPaid.trim()) : null;

  const coversPreviewTotal = useMemo(() => {
    if (status !== 'covers_other') return 0;
    const coveredSum = coveredShareIds.reduce((acc, cid) => {
      const target = siblingShares.find((s) => s.id === cid);
      return acc + Number(target?.amount_owed || 0);
    }, 0);
    return (owedNum ?? 0) + coveredSum;
  }, [status, coveredShareIds, siblingShares, owedNum]);

  const submit = async (event) => {
    event.preventDefault();
    setFormError('');

    const payload = { status };

    if (status === 'waived') {
      payload.amount_owed = 0;
      payload.amount_paid = 0;
    } else {
      const parsedOwed = parseNonNegativeInput(amountOwed, {
        allowEmpty: status === 'unpaid',
        label: 'Số tiền phải đóng',
      });
      if (!parsedOwed.ok) {
        setFormError(parsedOwed.error);
        return;
      }
      payload.amount_owed = parsedOwed.value;

      if (status === 'short') {
        if (parsedOwed.value === null || parsedOwed.value <= 0) {
          setFormError('Số tiền phải đóng phải lớn hơn 0 khi chọn trạng thái Thiếu.');
          return;
        }
        const parsedPaid = parseNonNegativeInput(amountPaid, { label: 'Số tiền đã đóng' });
        if (!parsedPaid.ok) {
          setFormError(parsedPaid.error);
          return;
        }
        if (parsedPaid.value <= 0 || parsedPaid.value >= parsedOwed.value) {
          setFormError('Số tiền đã đóng phải lớn hơn 0 và nhỏ hơn số tiền phải đóng.');
          return;
        }
        payload.amount_paid = parsedPaid.value;
      } else if (status === 'advanced') {
        const parsedPaid = parseNonNegativeInput(amountPaid, { label: 'Số tiền ứng trước' });
        if (!parsedPaid.ok) {
          setFormError(parsedPaid.error);
          return;
        }
        if (parsedPaid.value <= 0) {
          setFormError('Số tiền ứng trước phải lớn hơn 0.');
          return;
        }
        if (parsedPaid.value < parsedOwed.value) {
          setFormError('Số tiền ứng trước phải lớn hơn hoặc bằng số tiền phải đóng.');
          return;
        }
        payload.amount_paid = parsedPaid.value;
      } else if (status === 'covers_other') {
        if (coveredShareIds.length === 0) {
          setFormError('Vui lòng chọn ít nhất 1 thành viên được bao.');
          return;
        }
        const hasMissingTargetOwed = coveredShareIds.some((cid) => {
          const target = siblingShares.find((s) => s.id === cid);
          return !target || target.amount_owed === null || target.amount_owed === undefined;
        });
        if (hasMissingTargetOwed) {
          setFormError('Thành viên được bao cần có số tiền phải đóng trước khi chọn Bao.');
          return;
        }
        payload.covered_share_ids = coveredShareIds;
      } else if (status === 'covered') {
        if (!coveredByShareId) {
          setFormError('Vui lòng chọn thành viên bao cho ô này.');
          return;
        }
        const selectedPayer = siblingShares.find((s) => s.id === Number(coveredByShareId));
        if (!selectedPayer || selectedPayer.amount_owed === null || selectedPayer.amount_owed === undefined) {
          setFormError('Người bao cần có số tiền phải đóng trước khi liên kết.');
          return;
        }
        payload.covered_by_share_id = Number(coveredByShareId);
      }
    }

    setSaving(true);
    try {
      const updated = await planService.updateExpenseShare(planId, share.id, payload);
      onSaved(updated);
    } catch (err) {
      setFormError(err.message || 'Không thể cập nhật ô chi phí.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal title="Cập nhật ô chi phí" onClose={onClose}>
      <div className="share-modal-context">
        <strong>{member.name}</strong>
        <span>{item.location_name}</span>
      </div>

      {formError && <div className="inline-error" role="alert">{formError}</div>}

      <form onSubmit={submit} className="share-modal-form">
        <fieldset className="share-status-picker">
          <legend>Trạng thái đóng tiền</legend>
          <div className="share-status-grid">
            {EXPENSE_SHARE_STATUSES.map((code) => (
              <button
                key={code}
                type="button"
                aria-pressed={status === code}
                className={`share-status-option status-${code} ${status === code ? 'is-selected' : ''}`}
                onClick={() => handleStatusChange(code)}
              >
                {EXPENSE_SHARE_STATUS_LABELS[code]}
              </button>
            ))}
          </div>
        </fieldset>

        {status !== 'waived' ? (
          <label className="field">
            <span>{status === 'covers_other' ? 'Phần của người bao (VND)' : 'Phần phải đóng (VND)'}</span>
            <input
              type="text"
              inputMode="numeric"
              value={amountOwed}
              onChange={(event) => setAmountOwed(event.target.value)}
              placeholder={status === 'unpaid' ? 'Để trống nếu chưa nhập' : 'Nhập số nguyên VND'}
            />
          </label>
        ) : (
          <p className="share-modal-note">
            Ô ở trạng thái <strong>Miễn phí</strong> sẽ đặt phần phải đóng = 0đ và loại khỏi tổng nhóm.
          </p>
        )}

        {(status === 'short' || status === 'advanced') && (
          <label className="field">
            <span>{status === 'short' ? 'Số tiền đã đóng thực tế (VND)' : 'Tổng tiền đã ứng trước (VND)'}</span>
            <input
              type="text"
              inputMode="numeric"
              value={amountPaid}
              onChange={(event) => setAmountPaid(event.target.value)}
              placeholder="Nhập số nguyên VND"
            />
            {status === 'short' && owedNum !== null && paidNum !== null && paidNum > 0 && paidNum < owedNum && (
              <small className="share-calc-hint is-owing">Còn thiếu: {formatVnd(owedNum - paidNum)}</small>
            )}
            {status === 'advanced' && owedNum !== null && paidNum !== null && paidNum >= owedNum && (
              <small className="share-calc-hint is-credit">
                Được nhóm hoàn lại: {formatVnd(paidNum - owedNum)}
              </small>
            )}
            {status === 'advanced' && owedNum !== null && paidNum !== null && paidNum < owedNum && (
              <small className="share-calc-hint is-owing">
                Số tiền ứng trước phải lớn hơn hoặc bằng phần phải đóng ({formatVnd(owedNum)})
              </small>
            )}
          </label>
        )}

        {status === 'covers_other' && (
          <div className="share-relation-box">
            <span className="share-relation-label">Chọn thành viên được bao (cùng địa điểm)</span>
            {coverableShares.length === 0 ? (
              <p className="share-modal-note">Chưa có thành viên khác hợp lệ để chọn bao ở địa điểm này.</p>
            ) : (
              <div className="share-cover-list">
                {coverableShares.map((target) => {
                  const targetMember = memberById.get(target.plan_member_id);
                  const checked = coveredShareIds.includes(target.id);
                  const missingOwed = target.amount_owed === null || target.amount_owed === undefined;
                  return (
                    <label key={target.id} className={`share-cover-option ${missingOwed && !checked ? 'is-disabled' : ''}`}>
                      <input
                        type="checkbox"
                        checked={checked}
                        disabled={missingOwed && !checked}
                        onChange={() => toggleCoveredId(target.id)}
                      />
                      <span>{targetMember?.name || `Thành viên #${target.plan_member_id}`}</span>
                      <small>{missingOwed ? 'Chưa nhập tiền' : formatVnd(target.amount_owed)}</small>
                    </label>
                  );
                })}
              </div>
            )}
            <p className="share-calc-hint">
              Tổng tiền {member.name} phải trả (tự tính): <strong>{formatVnd(coversPreviewTotal)}</strong>
            </p>
          </div>
        )}

        {status === 'covered' && (
          <label className="field">
            <span>Được bao bởi thành viên</span>
            <select value={coveredByShareId} onChange={(event) => setCoveredByShareId(event.target.value)}>
              <option value="">-- Chọn người bao --</option>
              {payerCandidates.map((candidate) => {
                const candidateMember = memberById.get(candidate.plan_member_id);
                const missingOwed = candidate.amount_owed === null || candidate.amount_owed === undefined;
                return (
                  <option
                    key={candidate.id}
                    value={candidate.id}
                    disabled={missingOwed && String(candidate.id) !== coveredByShareId}
                  >
                    {candidateMember?.name || `Thành viên #${candidate.plan_member_id}`}
                    {missingOwed ? ' (chưa nhập tiền)' : ` (${formatVnd(candidate.amount_owed)})`}
                  </option>
                );
              })}
            </select>
          </label>
        )}

        {share.paid_at && (
          <p className="share-modal-meta">Cập nhật đóng tiền gần nhất: {String(share.paid_at).slice(0, 16).replace('T', ' ')}</p>
        )}

        <div className="modal-actions">
          <button type="button" className="btn btn-ghost" onClick={onClose} disabled={saving}>Hủy</button>
          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving ? 'Đang lưu...' : 'Lưu thay đổi'}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function CustomExpenseModal({ planId, activeMemberCount, onClose, onSaved }) {
  const [name, setName] = useState('');
  const [actualCost, setActualCost] = useState('');
  const [busy, setBusy] = useState('');
  const [formError, setFormError] = useState('');

  const save = async (split) => {
    const cleanedName = name.trim();
    if (!cleanedName) {
      setFormError('Tên cột chi phí là bắt buộc.');
      return;
    }
    const parsed = parseNonNegativeInput(actualCost, {
      allowEmpty: !split,
      label: 'Giá tiền',
    });
    if (!parsed.ok) {
      setFormError(parsed.error);
      return;
    }
    setBusy(split ? 'split' : 'save');
    setFormError('');
    try {
      let updated = await planService.createCustomExpense(planId, {
        name: cleanedName,
        actual_cost: parsed.value,
      });
      if (split) {
        const customItem = (updated.items ?? []).find((item) => item.custom_expense && item.location_name === cleanedName);
        if (!customItem) throw new Error('Không thể tìm cột chi phí vừa tạo.');
        updated = await planService.splitCustomExpense(planId, customItem.custom_expense_id, {
          actual_cost: parsed.value,
        });
      }
      onSaved(updated);
    } catch (err) {
      setFormError(err.message || 'Không thể thêm cột chi phí.');
    } finally {
      setBusy('');
    }
  };

  return (
    <Modal title="Thêm cột chi phí" onClose={onClose}>
      {formError && <div className="inline-error" role="alert">{formError}</div>}
      <label className="field">
        <span>Tên địa điểm/quán</span>
        <input
          value={name}
          onChange={(event) => setName(event.target.value)}
          placeholder="Ví dụ: Quán nem nướng địa phương"
          maxLength={150}
        />
      </label>
      <label className="field">
        <span>Tổng chi thực tế cả nhóm (VND)</span>
        <input
          type="text"
          inputMode="numeric"
          value={actualCost}
          onChange={(event) => setActualCost(event.target.value)}
          placeholder="Nhập tổng tiền VND"
        />
      </label>
      {Number(actualCost) > 0 && (
        <p className="share-modal-meta">
          Cả nhóm {activeMemberCount} người · Dự kiến {formatVnd(Number(actualCost))} tổng chi phí
        </p>
      )}
      <div className="modal-actions">
        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={Boolean(busy)}>Hủy</button>
        {item.custom_expense && (
          <button type="button" className="btn btn-danger-ghost" onClick={deleteCustom} disabled={Boolean(busy) || deleting}>
            {deleting ? 'Đang xóa...' : 'Xóa cột'}
          </button>
        )}
        <button type="button" className="btn btn-primary" disabled={Boolean(busy)} onClick={() => save(false)}>
          {busy === 'save' ? 'Đang lưu...' : 'Thêm cột'}
        </button>
        <button type="button" className="btn btn-primary" disabled={Boolean(busy)} onClick={() => save(true)}>
          {busy === 'split' ? 'Đang chia...' : 'Thêm và chia đều'}
        </button>
      </div>
    </Modal>
  );
}

function ItemActualCostModal({ planId, item, activeMemberCount, onClose, onSaved }) {
  const [actualCost, setActualCost] = useState(
    item.actual_cost === null || item.actual_cost === undefined ? '' : String(item.actual_cost),
  );
  const [busy, setBusy] = useState('');
  const [formError, setFormError] = useState('');
  const [deleting, setDeleting] = useState(false);

  const suggestedGroupCost = Number(item.estimated_cost || 0) * Math.max(1, activeMemberCount);

  const saveTotalOnly = async () => {
    setFormError('');
    const parsed = parseNonNegativeInput(actualCost, { allowEmpty: true, label: 'Tổng chi phí thực tế' });
    if (!parsed.ok) {
      setFormError(parsed.error);
      return;
    }
    setBusy('save');
    try {
      const updated = item.custom_expense
        ? await planService.updateCustomExpense(planId, item.custom_expense_id, { actual_cost: parsed.value })
        : await planService.updateItemActualCost(planId, item.id, { actual_cost: parsed.value });
      onSaved(updated);
    } catch (err) {
      setFormError(err.message || 'Không thể cập nhật tổng chi phí địa điểm.');
    } finally {
      setBusy('');
    }
  };

  const saveAndSplit = async () => {
    setFormError('');
    const parsed = parseNonNegativeInput(actualCost, { allowEmpty: false, label: 'Tổng chi phí thực tế' });
    if (!parsed.ok) {
      setFormError(parsed.error);
      return;
    }
    setBusy('split');
    try {
      const updated = item.custom_expense
        ? await planService.splitCustomExpense(planId, item.custom_expense_id, { actual_cost: parsed.value })
        : await planService.splitItemEvenly(planId, item.id, { actual_cost: parsed.value });
      onSaved(updated);
    } catch (err) {
      setFormError(err.message || 'Không thể chia tiền cho địa điểm.');
    } finally {
      setBusy('');
    }
  };

  const deleteCustom = async () => {
    if (!item.custom_expense || !window.confirm(`Xóa cột chi phí "${item.location_name}"?`)) return;
    setDeleting(true);
    setFormError('');
    try {
      const updated = await planService.deleteCustomExpense(planId, item.custom_expense_id);
      onSaved(updated);
    } catch (err) {
      setFormError(err.message || 'Không thể xóa cột chi phí.');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <Modal title={item.custom_expense ? 'Cột chi phí tùy chỉnh' : 'Chi phí thực tế địa điểm'} onClose={onClose}>
      <div className="share-modal-context">
        <strong>{item.location_name}</strong>
        <span>
          {item.custom_expense
            ? 'Chi phí ghi bổ sung ngoài lịch trình địa điểm'
            : `Dự tính ${formatVnd(item.estimated_cost ?? 0)}/người${suggestedGroupCost > 0 ? ` · Cả nhóm (${activeMemberCount} người): ${formatVnd(suggestedGroupCost)}` : ''}`}
        </span>
      </div>

      {formError && <div className="inline-error" role="alert">{formError}</div>}

      <label className="field">
        <span>Tổng chi thực tế cả nhóm (VND)</span>
        <input
          type="text"
          inputMode="numeric"
          value={actualCost}
          onChange={(event) => setActualCost(event.target.value)}
          placeholder="Nhập tổng tiền VND của cả nhóm"
        />
      </label>

      {suggestedGroupCost > 0 && (
        <button
          type="button"
          className="btn btn-ghost btn-sm item-cost-suggest-btn"
          onClick={() => setActualCost(String(suggestedGroupCost))}
        >
          Điền theo dự tính cả nhóm ({formatVnd(suggestedGroupCost)})
        </button>
      )}

      <p className="share-modal-note">
        Nút <strong>Chia tiền</strong> sẽ chia đều tổng này cho các thành viên đang hoạt động (trừ ô Miễn phí), giữ nguyên số liệu cũ của thành viên đã rời nhóm; phần dư lẻ cộng +1đ cho các thành viên đầu danh sách.
      </p>

      <div className="modal-actions">
        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={Boolean(busy)}>Hủy</button>
        <button type="button" className="btn btn-ghost" onClick={saveTotalOnly} disabled={Boolean(busy)}>
          {busy === 'save' ? 'Đang lưu...' : 'Chỉ lưu tổng'}
        </button>
        <button type="button" className="btn btn-primary" onClick={saveAndSplit} disabled={Boolean(busy)}>
          {busy === 'split' ? 'Đang chia tiền...' : 'Chia tiền'}
        </button>
      </div>
    </Modal>
  );
}
