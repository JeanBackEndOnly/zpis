export interface Department {
  id: number;
  department_name: string;
  department_code: string;
  organization?: string | null;
  head_employee_id?: number | null;
  head_name?: string | null;
}

export interface UnitSection {
  id: number;
  department_id: number;
  unit_section_name: string;
  unit_section_code: string;
  head_employee_id?: number | null;
  head_name?: string | null;
  department?: Department;
}

export interface Position {
  id: number;
  department_id: number;
  position_title: string;
  department?: Department;
}

export type DepartmentPayload = Omit<Department, 'id' | 'head_name'>;
export type UnitSectionPayload = Omit<UnitSection, 'id' | 'department' | 'head_name'>;
export type PositionPayload = Omit<Position, 'id' | 'department'>;