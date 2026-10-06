import { Check, X } from 'lucide-react';

export type StepState = 'pending' | 'loading' | 'done' | 'fail';

export interface ScanStep {
  state: StepState;
  title: string;
  detail: string;
}

function StepIcon({ state }: { state: StepState }) {
  if (state === 'done') {
    return (
      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-green-100 text-green-700">
        <Check className="h-4 w-4" />
      </span>
    );
  }
  if (state === 'fail') {
    return (
      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">
        <X className="h-4 w-4" />
      </span>
    );
  }
  if (state === 'loading') {
    return <span className="h-6 w-6 shrink-0 animate-spin rounded-full border-2 border-gray-200 border-t-red-600" />;
  }
  return <span className="h-6 w-6 shrink-0 rounded-full border-2 border-gray-200" />;
}

/** The little checklist shown above a scanner. */
export default function ScanSteps({ steps }: { steps: ScanStep[] }) {
  return (
    <ul className="space-y-3">
      {steps.map((step) => (
        <li key={step.title} className="flex items-start gap-3">
          <StepIcon state={step.state} />
          <div>
            <p className="text-sm font-medium text-gray-900">{step.title}</p>
            <p className="text-xs text-gray-500">{step.detail}</p>
          </div>
        </li>
      ))}
    </ul>
  );
}