import type { UserRole } from '../types/user';

/** Where each role lands after login. Payroll has no panel yet, so it goes to the portal home. */
export function homePathForRole(role: UserRole | undefined): string {
  switch (role) {
    case 'admin':
      return '/admin';
    case 'hr':
      return '/hr';
    case 'head':
      return '/head';
    case 'employee':
      return '/employee';
    default:
      return '/';
  }
}