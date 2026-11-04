// The Payroll portal (/payroll) and the Admin portal (/admin) share the payroll report screens.
// Payroll calls /payroll/..., Admin calls /admin/... (read only). The portal is told by the page address.
export function payrollApiBase(): '/admin' | '/payroll' {
  return window.location.pathname.startsWith('/admin') ? '/admin' : '/payroll';
}