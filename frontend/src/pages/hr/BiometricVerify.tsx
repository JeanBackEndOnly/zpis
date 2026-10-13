import BiometricVerify from '../admin/BiometricVerify';

// HR panel > Biometric Verify
// Scan a fingerprint or a face and see which employee it belongs to.
// It reuses the Admin page: biometricService picks the /hr/biometrics/identify/... endpoints
// automatically when the page is opened under /hr, and the backend (HR middleware + UserPolicy)
// decides what HR may do.
export default function HrBiometricVerify() {
  return <BiometricVerify />;
}