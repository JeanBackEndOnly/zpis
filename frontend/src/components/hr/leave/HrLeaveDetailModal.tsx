import { Ban, Check, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { formatDate } from '../../../lib/dateRange';
import { formatLongDate, fullName, leaveTypeText } from '../../../lib/leave';
import type { LeaveRequest } from '../../../types/leave';
import Button from '../../Button/Button';
import LeaveStatusBadge from '../../leave/LeaveStatusBadge';
import Modal from '../../Modal/Modal';

export type ReviewAction = 'approve' | 'disapprove' | 'void';

// The HR endpoints also return who reviewed the request
type ReviewedLeave = LeaveRequest & {
  reviewer?: { first_name: string; last_name: string } | null;
  reviewed_at?: string | null;
};

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{children}</dd>
    </div>
  );
}

/** Which review actions HR may take on this request (the server checks again). */
export function availableActions(leave: LeaveRequest): ReviewAction[] {
  // Separation of duties: nobody reviews their own request
  if (leave.is_own) return [];
  if (leave.leave_status === 'pending') return ['approve', 'disapprove', 'void'];
  if (leave.leave_status === 'approve' || leave.leave_status === 'cancellation_requested') return ['void'];
  return [];
}

export function voidLabel(leave: LeaveRequest) {
  return leave.leave_status === 'cancellation_requested' ? 'Confirm cancellation' : 'Void leave';
}

interface Props {
  leave: LeaveRequest | null;
  onClose: () => void;
  onAction: (action: ReviewAction, leave: LeaveRequest) => void;
}

export default function HrLeaveDetailModal({ leave, onClose, onAction }: Props) {
  const reviewed = leave as ReviewedLeave | null;
  const info = leave?.employee_information;
  const actions = leave ? availableActions(leave) : [];

  return (
    <Modal open={leave !== null} title="Leave request" size="lg" onClose={onClose}>
      {leave && (
        <div>
          <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
            <div className="min-w-0">
              <p className="font-semibold [overflow-wrap:anywhere]">{fullName(info?.user)}</p>
              <p className="text-sm text-gray-500">
                {info?.employment_id ?? '—'} · {info?.department?.department_name ?? '—'}
                {info?.unit_section ? ` · ${info.unit_section.unit_section_name}` : ''}
              </p>
            </div>
            <LeaveStatusBadge status={leave.leave_status} />
          </div>

          {leave.is_own && (
            <p className="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">
              This is your own request. Another HR user must review it.
            </p>
          )}

          <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Item label="Leave applied for">{leaveTypeText(leave)}</Item>
            <Item label="Requested on">{formatDate(leave.request_date)}</Item>
            <div className="sm:col-span-2">
              <Item label="Course / purpose">{leave.purpose}</Item>
            </div>
            <Item label="No. of days">{leave.number_of_days}</Item>
            <Item label="Contact no. while on leave">{leave.contact}</Item>
            <Item label="Section head">{leave.section_head || '—'}</Item>
            <Item label="Department head">{leave.department_head || '—'}</Item>
          </dl>

          <div className="mt-5">
            <p className="mb-2 text-xs text-gray-500">Inclusive dates</p>
            <div className="flex flex-wrap gap-2">
              {leave.leave_dates.map((d) => (
                <span key={d.id} className="rounded-full bg-red-50 px-3 py-1 text-xs font-medium text-red-700">
                  {formatLongDate(d.leave_date)}
                </span>
              ))}
            </div>
          </div>

          {leave.endorsed_by && (
            <div className="mt-5 rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-800">
              <p className="font-medium">
                Endorsed by {leave.endorser ? `${leave.endorser.first_name} ${leave.endorser.last_name}` : 'the Head'}
                {leave.endorsed_at ? ` · ${formatDate(leave.endorsed_at)}` : ''}
              </p>
              {leave.endorse_remark && <p className="mt-0.5 [overflow-wrap:anywhere]">{leave.endorse_remark}</p>}
            </div>
          )}

          {reviewed?.reviewer && (
            <div className="mt-5">
              <p className="text-xs text-gray-500">Reviewed by</p>
              <p className="mt-0.5 text-sm font-medium text-gray-900">
                {reviewed.reviewer.first_name} {reviewed.reviewer.last_name}
                {reviewed.reviewed_at ? ` · ${formatDate(reviewed.reviewed_at)}` : ''}
              </p>
            </div>
          )}
          {leave.review_remark && (
            <div className="mt-5">
              <p className="text-xs text-gray-500">Reviewer remark</p>
              <p className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{leave.review_remark}</p>
            </div>
          )}
          {leave.cancel_reason && (
            <div className="mt-5">
              <p className="text-xs text-gray-500">Cancellation reason</p>
              <p className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{leave.cancel_reason}</p>
            </div>
          )}

          <div className="mt-6 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={onClose}>Close</Button>
            {actions.includes('void') && (
              <Button variant="danger" onClick={() => onAction('void', leave)}>
                <Ban className="h-4 w-4" />
                {voidLabel(leave)}
              </Button>
            )}
            {actions.includes('disapprove') && (
              <Button variant="danger" onClick={() => onAction('disapprove', leave)}>
                <X className="h-4 w-4" />
                Disapprove
              </Button>
            )}
            {actions.includes('approve') && (
              <Button variant="success" onClick={() => onAction('approve', leave)}>
                <Check className="h-4 w-4" />
                Approve
              </Button>
            )}
          </div>
        </div>
      )}
    </Modal>
  );
}