// What a setting value looks like: text, a number or an ordered list of codes
export type PayrollSettingValue = string | number | string[];

export type PayrollSettingType = 'enum' | 'int' | 'decimal' | 'list';

export interface PayrollSettingOption {
  value: string;
  label: string;
}

// The next change of a setting that has not started yet
export interface PayrollSettingUpcoming {
  value: PayrollSettingValue;
  effective_from: string;
  reason: string | null;
  updated_by: string | null;
}

// One setting of GET /admin/payroll-settings
export interface PayrollSetting {
  key: string;
  label: string;
  group: string;
  description: string;
  type: PayrollSettingType;
  options: PayrollSettingOption[];
  min: number | null;
  max: number | null;
  unit: string | null;
  value: PayrollSettingValue; // the value in force today
  effective_from: string | null; // since when
  reason: string | null;
  updated_by: string | null;
  updated_at: string | null;
  upcoming: PayrollSettingUpcoming | null;
}

export interface PayrollSettingsData {
  today: string;
  settings: PayrollSetting[];
}

// One row of GET /admin/payroll-settings/{key}/history
export interface PayrollSettingHistoryRow {
  id: number;
  value: PayrollSettingValue;
  effective_from: string;
  is_upcoming: boolean;
  reason: string | null;
  updated_by: string | null;
  updated_at: string | null;
}

// Body of PUT /admin/payroll-settings/{key}
export interface PayrollSettingPayload {
  value: PayrollSettingValue;
  effective_from: string;
  reason: string;
}