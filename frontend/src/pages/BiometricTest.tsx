import { ArrowLeft, Fingerprint, ScanFace } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import FaceScanner from '../components/biometrics/FaceScanner';
import FingerprintScanner from '../components/biometrics/FingerprintScanner';
import Tabs, { type TabItem } from '../components/Tabs/Tabs';

type TabId = 'fingerprint' | 'face';

const tabs: TabItem<TabId>[] = [
  { id: 'fingerprint', label: 'Fingerprint', icon: Fingerprint },
  { id: 'face', label: 'Face recognition', shortLabel: 'Face', icon: ScanFace },
];

/** Public page: only checks that the fingerprint reader and the camera work. Nothing is saved or identified. */
export default function BiometricTest() {
  const [tab, setTab] = useState<TabId>('fingerprint');

  return (
    <div className="min-h-screen bg-gray-50 px-4 py-8">
      <div className="mx-auto w-full max-w-xl">
        <Link
          to="/login"
          className="mb-6 inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-red-600"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to sign in
        </Link>

        <div className="rounded-2xl border border-gray-200 bg-white shadow-sm">
          <div className="flex items-center gap-3 p-6 pb-4">
            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
              <Fingerprint className="h-5 w-5" />
            </span>
            <div>
              <h1 className="text-lg font-semibold tracking-tight">Biometric device test</h1>
              <p className="text-sm text-gray-500">Check that your fingerprint reader and camera work.</p>
            </div>
          </div>

          <Tabs tabs={tabs} active={tab} onChange={setTab} />

          {/* Only the open tab is mounted, so the reader and camera are released when you switch */}
          <div className="p-6">
            {tab === 'fingerprint' ? <FingerprintScanner required={1} /> : <FaceScanner required={1} />}
          </div>
        </div>
      </div>
    </div>
  );
}