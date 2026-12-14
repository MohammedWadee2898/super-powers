import { admin } from '@/api/adminEndpoints';
import type { BranchBox, BranchCashBoxes } from '@/api/adminTypes';
import type { ApiClient } from '@/api/client';

/**
 * One action on the branch's cash boxes, as kept by useOnlineWrite until the
 * server answers (sent again unchanged, with its operation_id).
 */
export type BoxAction =
  | { kind: 'start' }
  | { kind: 'receive'; boxId: number; label: string }
  | { kind: 'receive-type'; type: BranchBox['type']; boxIds: number[] }
  | { kind: 'electronic'; entryId: number; status: 'confirmed' | 'missing' | 'rejected'; amount: string }
  | { kind: 'audit'; boxId: number; label: string }
  | { kind: 'period'; week: string; boxIds: number[]; snapshot: string };

/** Sends the action to its endpoint (BranchClosingActions, the box audit, the period audit). */
export function sendBoxAction(api: ApiClient, branchId: number, action: BoxAction & { operation_id: string }) {
  const { operation_id } = action;
  switch (action.kind) {
    case 'start':
      return admin.branchAction(api, branchId, 'start', { operation_id });
    case 'receive':
      return admin.branchAction(api, branchId, 'receive', { operation_id, record: action.boxId });
    case 'receive-type':
      return admin.branchAction(api, branchId, 'receive-type', { operation_id, type: action.type, box_ids: action.boxIds });
    case 'electronic':
      return admin.branchAction(api, branchId, 'electronic', { operation_id, record: action.entryId, status: action.status });
    case 'audit':
      return admin.auditBox(api, action.boxId, { operation_id, confirmed: true });
    case 'period':
      return admin.auditPeriod(api, { operation_id, branch_id: branchId, week: action.week, box_ids: action.boxIds, snapshot: action.snapshot, confirmed: true });
  }
}

/** The types with two boxes or more to receive: those may be received in one go. */
export function receivableByType(boxes: BranchBox[]): { type: BranchBox['type']; boxIds: number[] }[] {
  const groups = new Map<BranchBox['type'], number[]>();
  for (const box of boxes.filter((item) => item.can_receive)) {
    groups.set(box.type, [...(groups.get(box.type) ?? []), box.id]);
  }
  return [...groups.entries()].filter(([, ids]) => ids.length > 1).map(([type, boxIds]) => ({ type, boxIds }));
}

/** The period audit the server offers, when the user may approve it and it holds boxes. */
export function periodToApprove(data: BranchCashBoxes): BoxAction | null {
  const period = data.period_audit;
  if (!data.access.approve_period || !period || period.box_ids.length === 0) {
    return null;
  }
  return { kind: 'period', week: data.week, boxIds: period.box_ids, snapshot: period.snapshot };
}
