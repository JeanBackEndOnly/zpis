import { Navigate, Outlet, useLocation } from 'react-router-dom';
import type { UserRole } from '../../types/user';
import { useAuth } from './useAuth';

interface Props {
  /** Roles allowed on these routes. Leave empty to allow any logged-in user. */
  roles?: UserRole[];
}

export default function RequireAuth({ roles }: Props) {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) return <p className="center">Loading...</p>;
  if (!user) return <Navigate to="/login" state={{ from: location }} replace />;
  if (roles && !roles.includes(user.user_role)) return <Navigate to="/" replace />;

  return <Outlet />;
}