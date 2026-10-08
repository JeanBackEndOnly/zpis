import { ArrowLeft, Archive, Briefcase, CalendarDays, Fingerprint, History, User } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import AuditLogTab from '../../components/admin/profile/AuditLogTab';
import BiometricsTab from '../../components/admin/profile/BiometricsTab';
import EmploymentTab from '../../components/admin/profile/EmploymentTab';
import LeaveTab from '../../components/admin/profile/LeaveTab';
import PersonalTab from '../../components/admin/profile/PersonalTab';
import ProfileCard from '../../components/admin/profile/ProfileCard';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import Tabs, { type TabItem } from '../../components/Tabs/Tabs';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { employeeProfileService } from '../../services/admin/employeeProfileService';
import type { EmployeeProfile as Profile } from '../../types/admin/employeeProfile';
import type { ApiResponse } from '../../types/api';

type TabId = 'personal' | 'employment' | 'leave' | 'biometrics' | 'audit';

const tabs: TabItem<TabId>[] = [
  { id: 'personal', label: 'Personal Information', icon: User },
  { id: 'employment', label: 'Employment Details', icon: Briefcase },
  { id: 'leave', label: 'Leave Details', icon: CalendarDays },
  { id: 'biometrics', label: 'Biometrics', icon: Fingerprint },
  { id: 'audit', label: 'Audit Log', shortLabel: 'Audit', icon: History },
];

export default function HrEmployeeProfile() {
  const { id } = useParams();
  const userId = Number(id);
  const toast = useToast();
  const navigate = useNavigate();

  const [profile, setProfile] = useState<Profile | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [tab, setTab] = useState<TabId>('personal');
  // Bumped after every save so the Audit Log tab reloads and shows the new entry
  const [auditRefresh, setAuditRefresh] = useState(0);

  const [archiveOpen, setArchiveOpen] = useState(false);
  const [archiving, setArchiving] = useState(false);
  const [archiveError, setArchiveError] = useState('');

  useEffect(() => {
    employeeProfileService
      .get(userId)
      .then((res) => setProfile(res.data))
      .catch((err) => setError(getErrorMessage(err)))
      .finally(() => setLoading(false));
  }, [userId]);

  // Every save returns the full profile, so the card and all tabs stay in sync
  function handleSaved(res: ApiResponse<Profile>) {
    setProfile(res.data);
    setAuditRefresh((n) => n + 1);
    toast.success(res.message);
  }

  async function handleArchive() {
    setArchiving(true);
    setArchiveError('');
    try {
      const res = await employeeProfileService.archive(userId);
      toast.success(res.message);
      navigate('/hr/employees', { replace: true });
    } catch (err) {
      setArchiveError(getErrorMessage(err));
    } finally {
      setArchiving(false);
    }
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <Link
          to="/hr/employees"
          className="inline-flex items-center gap-1.5 text-sm text-gray-500 transition hover:text-red-600"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to employee profiles
        </Link>

        {/* Only an employee with saved employment details has a record to archive */}
        {profile?.employment && (
          <Button variant="danger" onClick={() => setArchiveOpen(true)}>
            <Archive className="h-4 w-4" />
            Archive record
          </Button>
        )}
      </div>

      {loading ? (
        <p className="py-20 text-center text-gray-400">Loading...</p>
      ) : error || !profile ? (
        <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error || 'Employee not found.'}</p>
      ) : (
        <div className="grid gap-6 lg:grid-cols-[300px_1fr]">
          <ProfileCard profile={profile} />

          <div className="rounded-2xl border border-gray-200 bg-white shadow-sm">
            <Tabs tabs={tabs} active={tab} onChange={setTab} />
            {/* All tabs stay mounted so unsaved edits are kept when switching */}
            <div className="p-6">
              <div className={tab === 'personal' ? '' : 'hidden'}>
                <PersonalTab profile={profile} onSaved={handleSaved} />
              </div>
              <div className={tab === 'employment' ? '' : 'hidden'}>
                <EmploymentTab profile={profile} onSaved={handleSaved} />
              </div>
              <div className={tab === 'leave' ? '' : 'hidden'}>
                <LeaveTab profile={profile} onSaved={handleSaved} />
              </div>
              <div className={tab === 'biometrics' ? '' : 'hidden'}>
                <BiometricsTab userId={profile.user.id} employeeName={profile.user.full_name} />
              </div>
              <div className={tab === 'audit' ? '' : 'hidden'}>
                <AuditLogTab userId={profile.user.id} refreshKey={auditRefresh} />
              </div>
            </div>
          </div>
        </div>
      )}

      <Modal open={archiveOpen} title="Archive employee record" onClose={() => setArchiveOpen(false)}>
        <div className="flex gap-4">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600">
            <Archive className="h-5 w-5" />
          </div>
          <p className="text-sm text-gray-600">
            Are you sure you want to archive the employee record of{' '}
            <span className="font-semibold text-gray-900">{profile?.user.full_name}</span>? The account stays and
            the history is kept, but the record can no longer be edited.
          </p>
        </div>
        {archiveError && (
          <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{archiveError}</p>
        )}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setArchiveOpen(false)}>Cancel</Button>
          <Button onClick={handleArchive} loading={archiving}>
            <Archive className="h-4 w-4" />
            Archive
          </Button>
        </div>
      </Modal>
    </div>
  );
}