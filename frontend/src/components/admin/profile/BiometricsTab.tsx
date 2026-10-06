import { Fingerprint, ScanFace, type LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useToast } from '../../../hooks/useToast';
import { getErrorMessage } from '../../../lib/getErrorMessage';
import { biometricService } from '../../../services/admin/biometricService';
import type { ApiResponse } from '../../../types/api';
import type { BiometricInfo, BiometricStatus, BiometricType } from '../../../types/admin/biometrics';
import FaceScanner from '../../biometrics/FaceScanner';
import FingerprintScanner from '../../biometrics/FingerprintScanner';
import Button from '../../Button/Button';
import Modal from '../../Modal/Modal';

interface Props {
  userId: number;
  employeeName: string;
}

const labels: Record<BiometricType, { title: string; enroll: string; icon: LucideIcon }> = {
  fingerprint: { title: 'Fingerprint', enroll: 'Enroll Fingerprint', icon: Fingerprint },
  face: { title: 'Face recognition', enroll: 'Enroll Face', icon: ScanFace },
};

function formatDate(value: string | null): string {
  if (!value) return '—';
  return new Date(value).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });
}

function StatusPill({ enrolled }: { enrolled: boolean }) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
        enrolled ? 'bg-green-50 text-green-700 ring-green-600/20' : 'bg-gray-100 text-gray-600 ring-gray-500/20'
      }`}
    >
      <span className="h-1.5 w-1.5 rounded-full bg-current" />
      {enrolled ? 'Enrolled' : 'Not enrolled'}
    </span>
  );
}

interface EnrollModalProps {
  type: BiometricType;
  userId: number;
  employeeName: string;
  reenroll: boolean;
  onClose: () => void;
  onDone: (res: ApiResponse<BiometricStatus>) => void;
}

/** Step 1: the employee agrees. Step 2: scan 3 times and save. */
function EnrollModal({ type, userId, employeeName, reenroll, onClose, onDone }: EnrollModalProps) {
  const toast = useToast();
  const [consent, setConsent] = useState(false);
  const [started, setStarted] = useState(false);
  const [saving, setSaving] = useState(false);
  const { title } = labels[type];

  async function save(request: () => Promise<ApiResponse<BiometricStatus>>) {
    setSaving(true);
    try {
      onDone(await request());
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open size="lg" title={`${reenroll ? 'Re-enroll' : 'Enroll'} ${title.toLowerCase()}`} onClose={onClose}>
      {!started ? (
        <div>
          <p className="text-sm text-gray-600">
            You are about to {reenroll ? 're-enroll' : 'enroll'} the {title.toLowerCase()} of{' '}
            <span className="font-medium text-gray-900">{employeeName}</span>.
            {reenroll && ' The existing data will be replaced.'}
          </p>
          <label className="mt-4 flex items-start gap-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
            <input
              type="checkbox"
              checked={consent}
              onChange={(e) => setConsent(e.target.checked)}
              className="mt-0.5 h-4 w-4 accent-red-600"
            />
            <span>
              The employee has been informed and agrees to have their {title.toLowerCase()} recorded and used for
              identification. Biometric data is sensitive personal information.
            </span>
          </label>
          <div className="mt-5 flex justify-end gap-2">
            <Button variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button onClick={() => setStarted(true)} disabled={!consent}>
              Continue
            </Button>
          </div>
        </div>
      ) : type === 'fingerprint' ? (
        <FingerprintScanner
          required={3}
          submitLabel="Save fingerprint"
          submitting={saving}
          onSubmit={(samples) => void save(() => biometricService.enrollFingerprint(userId, samples))}
        />
      ) : (
        <FaceScanner
          required={3}
          submitLabel="Save face"
          submitting={saving}
          onSubmit={(descriptors) => void save(() => biometricService.enrollFace(userId, descriptors))}
        />
      )}
    </Modal>
  );
}

interface CardProps {
  type: BiometricType;
  info: BiometricInfo;
  onEnroll: () => void;
  onRevoke: () => void;
}

function BiometricCard({ type, info, onEnroll, onRevoke }: CardProps) {
  const { title, enroll, icon: Icon } = labels[type];

  return (
    <div className="rounded-xl border border-gray-200 p-5">
      <div className="flex items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
            <Icon className="h-5 w-5" />
          </span>
          <h3 className="font-semibold">{title}</h3>
        </div>
        <StatusPill enrolled={info.enrolled} />
      </div>

      <dl className="mt-5 space-y-3 text-sm">
        <div className="flex justify-between gap-4">
          <dt className="text-gray-500">Date enrolled</dt>
          <dd className="text-right font-medium text-gray-900">{formatDate(info.enrolled_at)}</dd>
        </div>
        <div className="flex justify-between gap-4">
          <dt className="text-gray-500">Enrolled by</dt>
          <dd className="text-right font-medium text-gray-900">{info.enrolled_by?.name ?? '—'}</dd>
        </div>
      </dl>

      <div className="mt-5 flex flex-wrap gap-2">
        {info.enrolled ? (
          <>
            <Button variant="secondary" onClick={onEnroll}>
              Re-enroll
            </Button>
            <Button variant="danger" onClick={onRevoke}>
              Revoke
            </Button>
          </>
        ) : (
          <Button onClick={onEnroll}>{enroll}</Button>
        )}
      </div>
    </div>
  );
}

export default function BiometricsTab({ userId, employeeName }: Props) {
  const toast = useToast();
  const [status, setStatus] = useState<BiometricStatus | null>(null);
  const [error, setError] = useState('');
  const [enrolling, setEnrolling] = useState<BiometricType | null>(null);
  const [revoking, setRevoking] = useState<BiometricType | null>(null);
  const [revokeBusy, setRevokeBusy] = useState(false);

  useEffect(() => {
    biometricService
      .status(userId)
      .then((res) => setStatus(res.data))
      .catch((err) => setError(getErrorMessage(err)));
  }, [userId]);

  function handleEnrolled(res: ApiResponse<BiometricStatus>) {
    setStatus(res.data);
    setEnrolling(null);
    toast.success(res.message);
  }

  async function handleRevoke() {
    if (!revoking) return;
    setRevokeBusy(true);
    try {
      const res = await biometricService.revoke(userId, revoking);
      setStatus(res.data);
      toast.success(res.message);
      setRevoking(null);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setRevokeBusy(false);
    }
  }

  if (error) return <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>;
  if (!status) return <p className="py-10 text-center text-gray-400">Loading...</p>;

  return (
    <div>
      <p className="mb-5 text-sm text-gray-500">
        Biometrics are stored encrypted and can only be used to identify the employee. Enrolling needs the
        employee to be present with their consent.
      </p>

      <div className="grid gap-4 md:grid-cols-2">
        {(['fingerprint', 'face'] as const).map((type) => (
          <BiometricCard
            key={type}
            type={type}
            info={status[type]}
            onEnroll={() => setEnrolling(type)}
            onRevoke={() => setRevoking(type)}
          />
        ))}
      </div>

      {enrolling && (
        <EnrollModal
          type={enrolling}
          userId={userId}
          employeeName={employeeName}
          reenroll={status[enrolling].enrolled}
          onClose={() => setEnrolling(null)}
          onDone={handleEnrolled}
        />
      )}

      <Modal
        open={revoking !== null}
        title={`Revoke ${revoking ? labels[revoking].title.toLowerCase() : ''}`}
        onClose={() => setRevoking(null)}
      >
        <p className="text-sm text-gray-600">
          This deletes the enrolled {revoking ? labels[revoking].title.toLowerCase() : ''} of{' '}
          <span className="font-medium text-gray-900">{employeeName}</span>. They will no longer be identified by it
          until it is enrolled again.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setRevoking(null)}>
            Cancel
          </Button>
          <Button variant="primary" onClick={() => void handleRevoke()} loading={revokeBusy}>
            Revoke
          </Button>
        </div>
      </Modal>
    </div>
  );
}