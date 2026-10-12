import { CalendarDays, Clock, LayoutDashboard, LogOut, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Button from '../components/Button/Button';
import NotificationBell from '../components/notifications/NotificationBell';
import { useAuth } from '../features/auth/useAuth';
import { homePathForRole } from '../lib/homePath';
import type { UserRole } from '../types/user';

const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";

const roleLabels: Record<UserRole, string> = {
  admin: 'Administrator',
  hr: 'Human Resources',
  payroll: 'Payroll',
  head: 'Department Head',
  employee: 'Employee',
};

const panelLabels: Partial<Record<UserRole, string>> = {
  admin: 'Continue to admin panel',
  hr: 'Continue to HR panel',
  head: 'Continue to Head panel',
  employee: 'Continue to Employee portal',
};

export default function Home() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [signingOut, setSigningOut] = useState(false);

  const role = user?.user_role;
  // Admin, HR, Head and Employee each have their own panel
  const hasPanel = role === 'admin' || role === 'hr' || role === 'head' || role === 'employee';

  // Payroll has no panel yet, so this page is its way into "My leave requests" and "My overtime requests".
  const showMyLeave = role === 'payroll';

  async function handleLogout() {
    if (signingOut) return;
    setSigningOut(true);
    await logout(); // revokes the token on the server, then clears it locally
    // replace: the Back button must not return to a signed-in page
    navigate('/login', { replace: true });
  }

  return (
    <div className="flex min-h-screen flex-col bg-gray-50">
      {/* Payroll has no panel, so its notification bell lives on this page */}
      {role === 'payroll' && (
        <div className="fixed right-4 top-4 z-20 rounded-xl border border-gray-200 bg-white shadow-sm">
          <NotificationBell />
        </div>
      )}

      <main className="flex flex-1 items-center justify-center p-6">
        <div className="w-full max-w-md overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
          <div className="h-1.5 bg-red-600" />

          <div className="p-8">
            <div className="flex flex-col items-center text-center">
              <img src="/logo.jpg" alt={`${HOSPITAL_NAME} logo`} className="h-20 w-20 object-contain" />
              <p className="mt-3 text-xs font-semibold uppercase leading-snug tracking-wide text-red-700">
                {HOSPITAL_NAME}
              </p>
              <p className="mt-1 text-sm text-gray-500">Human Resources Portal</p>
            </div>

            <div className="my-6 border-t border-gray-100" />

            <div className="text-center">
              <p className="text-xs font-medium uppercase tracking-wide text-gray-400">Signed in as</p>
              <p className="mt-1 break-all text-base font-semibold text-gray-900">{user?.email}</p>
              {role && (
                <span className="mt-3 inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1 text-xs font-medium text-red-700">
                  <ShieldCheck className="h-3.5 w-3.5" />
                  {roleLabels[role] ?? role}
                </span>
              )}
            </div>

            <div className="mt-8 flex flex-col gap-3">
              {hasPanel && (
                <Link
                  to={homePathForRole(role)}
                  className="inline-flex items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-red-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-red-500/30"
                >
                  <LayoutDashboard className="h-4 w-4" />
                  {panelLabels[role]}
                </Link>
              )}

              {showMyLeave && (
                <>
                  <Link
                    to="/leave"
                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-red-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-red-500/30"
                  >
                    <CalendarDays className="h-4 w-4" />
                    My leave requests
                  </Link>
                  <Link
                    to="/overtime"
                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-red-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-red-500/30"
                  >
                    <Clock className="h-4 w-4" />
                    My overtime requests
                  </Link>
                </>
              )}

              <Button variant="secondary" className="py-2.5" onClick={handleLogout} loading={signingOut}>
                <LogOut className="h-4 w-4" />
                Sign out
              </Button>
            </div>

            <p className="mt-6 text-center text-xs text-gray-400">
              Signing out ends your session on this device. Always sign out when using a shared computer.
            </p>
          </div>
        </div>
      </main>

      <footer className="px-4 pb-6 text-center text-xs text-gray-400">
        &copy; {new Date().getFullYear()} {HOSPITAL_NAME}
      </footer>
    </div>
  );
}