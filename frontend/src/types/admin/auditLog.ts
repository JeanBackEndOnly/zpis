// One row of GET /admin/audit-logs
export interface AuditLogRow {
  id: number;
  module: string;
  action: string;
  actor_name: string;
  actor_role: string | null;
  subject_type: string | null; // "Account", "Department", "201 document", ...
  subject_id: number | null;
  subject_name: string | null;
  old_values: Record<string, unknown>;
  new_values: Record<string, unknown>;
  reason: string | null;
  is_override: boolean;
  ip_address: string | null;
  created_at: string;
}

export interface AuditLogFilterOptions {
  modules: string[];
  actions: string[];
}

export interface AuditLogParams {
  page?: number;
  search?: string;
  module?: string;
  action?: string;
  user_role?: string;
  override?: 1;
  date_from?: string;
  date_to?: string;
}