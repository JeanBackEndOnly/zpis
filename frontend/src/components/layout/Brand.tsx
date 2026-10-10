const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";
const SYSTEM_NAME = 'ZPMS';

// Sidebar brand for the admin and HR panels: the hospital logo and the system name
export default function Brand() {
  return (
    <div className="flex items-center gap-3 px-2">
      <img
        src="/logo.jpg"
        alt={`${HOSPITAL_NAME} logo`}
        className="h-10 w-10 shrink-0 rounded-full bg-white object-contain ring-1 ring-gray-200"
      />
      <span className="text-lg font-bold tracking-wide text-red-700">{SYSTEM_NAME}</span>
    </div>
  );
}