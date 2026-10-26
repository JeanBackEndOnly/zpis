import type { UserRole } from '../types/user';

/** Where each role lands after login. */
export function homePathForRole(role: UserRole | undefined): string {
  switch (role) {
    case 'admin':
      return '/admin';
    case 'hr':
      return '/hr';
    case 'payroll':
      return '/payroll';
    case 'head':
      return '/head';
    case 'employee':
      return '/employee';
    default:
      return '/';
  }
}