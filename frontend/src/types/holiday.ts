export type HolidayType = 'regular' | 'special_non_working' | 'special_working' | 'local';
export type HolidayScope = 'all' | 'department';

// One row of GET /admin/holidays (or /payroll/holidays)
export interface Holiday {
  id: number;
  holiday_date: string; // YYYY-MM-DD
  name: string;
  type: HolidayType;
  type_label: string;
  year: number;
  scope: HolidayScope;
  department_id: number | null;
  department_name: string | null;
}

export interface HolidayDepartment {
  id: number;
  department_name: string;
}

export interface HolidayTypeOption {
  value: HolidayType;
  label: string;
}

export interface HolidayListData {
  year: number;
  holidays: Holiday[];
  years: number[];
  departments: HolidayDepartment[];
  types: HolidayTypeOption[];
}

export interface HolidayListParams {
  year?: number;
  type?: string;
  department_id?: number | string;
}

// Body of POST and PUT
export interface HolidayPayload {
  holiday_date: string;
  name: string;
  type: HolidayType;
  scope: HolidayScope;
  department_id: number | null;
}

export interface HolidayCopyPayload {
  from_year: number;
  to_year: number;
}