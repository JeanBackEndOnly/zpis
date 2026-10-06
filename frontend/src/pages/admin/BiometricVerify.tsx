import { Fingerprint, ScanFace } from 'lucide-react';
import { useState } from 'react';
import FaceScanner from '../../components/biometrics/FaceScanner';
import FingerprintScanner from '../../components/biometrics/FingerprintScanner';
import Tabs, { type TabItem } from '../../components/Tabs/Tabs';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { biometricService } from '../../services/admin/biometricService';
import type { IdentifyResult } from '../../types/admin/biometrics';

type TabId = 'fingerprint' | 'face';

const tabs: TabItem<TabId>[] = [
  { id: 'fingerprint', label: 'Fingerprint', icon: Fingerprint },
  { id: 'face', label: 'Face recognition', shortLabel: 'Face', icon: ScanFace },
];

function ResultCard({ result }: { result: IdentifyResult }) {
  if (!result.matched || !result.employee) {
    return (
      <div className="rounded-xl border border-red-200 bg-red-50 p-5">
        <p className="font-semibold text-red-700">No match</p>
        <p className="mt-1 text-sm text-red-600">
          This scan does not match any enrolled employee. Try again, or enroll the employee first.
        </p>
      </div>
    );
  }

  const { employee } = result;
  return (
    <div className="rounded-xl border border-green-200 bg-green-50 p-5">
      <p className="text-sm font-medium text-green-700">Employee identified</p>
      <p className="mt-1 text-xl font-semibold text-gray-900">{employee.full_name}</p>
      <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
        <div>
          <dt className="text-gray-500">Employee ID</dt>
          <dd className="font-medium text-gray-900">{employee.employment_id ?? '—'}</dd>
        </div>
        <div>
          <dt className="text-gray-500">Role</dt>
          <dd className="font-medium capitalize text-gray-900">{employee.user_role}</dd>
        </div>
        <div>
          <dt className="text-gray-500">Email</dt>
          <dd className="break-all font-medium text-gray-900">{employee.email}</dd>
        </div>
        {result.score !== null && (
          <div>
            <dt className="text-gray-500">Match score</dt>
            <dd className="font-medium text-gray-900">{result.score}%</dd>
          </div>
        )}
      </dl>
    </div>
  );
}

/** Admin / HR: scan a fingerprint or a face and see which employee it belongs to. */
export default function BiometricVerify() {
  const toast = useToast();
  const [tab, setTab] = useState<TabId>('fingerprint');
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<IdentifyResult | null>(null);

  function changeTab(next: TabId) {
    setTab(next);
    setResult(null);
  }

  async function identify(request: () => Promise<{ data: IdentifyResult }>) {
    setBusy(true);
    setResult(null);
    try {
      setResult((await request()).data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div>
      <div className="mb-6">
        <h1 className="text-2xl font-semibold tracking-tight">Biometric Verify</h1>
        <p className="mt-1 text-sm text-gray-500">Scan a fingerprint or a face to find out which employee it belongs to.</p>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="rounded-2xl border border-gray-200 bg-white shadow-sm">
          <Tabs tabs={tabs} active={tab} onChange={changeTab} />
          <div className="p-6">
            {tab === 'fingerprint' ? (
              <FingerprintScanner
                required={1}
                submitLabel="Identify"
                submitting={busy}
                onSubmit={([probe]) => void identify(() => biometricService.identifyFingerprint(probe))}
              />
            ) : (
              <FaceScanner
                required={1}
                submitLabel="Identify"
                submitting={busy}
                onSubmit={([descriptor]) => void identify(() => biometricService.identifyFace(descriptor))}
              />
            )}
          </div>
        </div>

        <div>
          {result ? (
            <ResultCard result={result} />
          ) : (
            <div className="rounded-xl border border-dashed border-gray-200 p-8 text-center text-sm text-gray-400">
              {busy ? 'Checking...' : 'The result will appear here.'}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}