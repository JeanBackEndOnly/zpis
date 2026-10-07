import { ArrowRight, Fingerprint } from 'lucide-react';
import { Link, Navigate } from 'react-router-dom';
import LoginForm from '../features/auth/LoginForm';
import { useAuth } from '../features/auth/useAuth';
import { homePathForRole } from '../lib/homePath';

const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";

export default function Login() {
  const { user } = useAuth();
  if (user) return <Navigate to={homePathForRole(user.user_role)} replace />;

  return (
    <div className="flex min-h-screen flex-col">
      <Link
        to="/attendance"
        className="flex shrink-0 items-center justify-center gap-2 bg-gray-900 px-4 py-2.5 text-center text-sm font-medium text-white transition hover:bg-gray-800"
      >
        <Fingerprint className="h-4 w-4 shrink-0" />
        <span>Official Attendance &mdash; Check-In / Check-Out</span>
        <ArrowRight className="h-4 w-4 shrink-0" />
      </Link>

      <div className="grid flex-1 lg:grid-cols-2">
        <div className="relative hidden flex-col items-center justify-center overflow-hidden bg-red-700 p-12 text-center text-white lg:flex">
          <div className="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-white/10" />
          <div className="pointer-events-none absolute -bottom-32 -left-20 h-96 w-96 rounded-full bg-white/5" />

          <div className="relative flex h-56 w-56 items-center justify-center overflow-hidden rounded-full bg-white shadow-xl ring-4 ring-white/30">
            <img src="/logo.jpg" alt={`${HOSPITAL_NAME} logo`} className="h-full w-full object-contain" />
          </div>

          <h1 className="relative mt-8 max-w-md text-3xl font-semibold uppercase leading-tight tracking-wide">
            {HOSPITAL_NAME}
          </h1>
          <p className="relative mt-3 max-w-md text-red-100">Human Resources Portal</p>

          <p className="absolute bottom-6 text-sm text-red-200">
            &copy; {new Date().getFullYear()} {HOSPITAL_NAME}
          </p>
        </div>

        <div className="flex items-center justify-center bg-white p-6">
          <div className="w-full max-w-sm">
            {/* The red panel is hidden on small screens, so show the logo and name here instead */}
            <div className="mb-8 flex flex-col items-center text-center lg:hidden">
              <img src="/logo.jpg" alt={`${HOSPITAL_NAME} logo`} className="h-28 w-28 object-contain" />
              <p className="mt-3 text-sm font-semibold uppercase leading-snug tracking-wide text-red-700">
                {HOSPITAL_NAME}
              </p>
            </div>

            <h2 className="text-2xl font-semibold tracking-tight">Welcome back</h2>
            <p className="mb-8 mt-1 text-sm text-gray-500">Sign in to continue to your dashboard.</p>
            <LoginForm />
          </div>
        </div>
      </div>
    </div>
  );
}