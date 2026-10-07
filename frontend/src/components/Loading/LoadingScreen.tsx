const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";

interface Props {
  message?: string;
}

// Full-page loading state shown while the saved session is being verified
export default function LoadingScreen({ message = 'Verifying your session' }: Props) {
  return (
    <div
      role="status"
      aria-live="polite"
      className="flex min-h-screen flex-col items-center justify-center bg-gray-50 p-6 text-center"
    >
      <div className="relative flex h-24 w-24 items-center justify-center">
        {/* Track and spinning arc around the logo */}
        <span className="absolute inset-0 rounded-full border-4 border-red-100" />
        <span className="absolute inset-0 animate-spin rounded-full border-4 border-transparent border-t-red-600" />
        <img
          src="/logo.jpg"
          alt=""
          className="h-16 w-16 rounded-full bg-white object-contain"
        />
      </div>

      <p className="mt-6 text-xs font-semibold uppercase tracking-wide text-red-700">{HOSPITAL_NAME}</p>
      <p className="mt-1 text-sm text-gray-500">Human Resources Portal</p>

      <p className="mt-6 text-sm font-medium text-gray-700">{message}&hellip;</p>
      <span className="sr-only">Please wait while the page loads.</span>
    </div>
  );
}