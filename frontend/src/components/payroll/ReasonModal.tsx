import { useState, type FormEvent, type ReactNode } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';

interface Props {
  title: string;
  confirmLabel: string;
  intro?: string;
  /** Extra fields shown above the reason (for example the period of a reversal) */
  children?: ReactNode;
  onConfirm: (reason: string) => Promise<void>;
  onClose: () => void;
}

/** Ask for a reason, then run the action. Mount it only while it is open. */
export default function ReasonModal({ title, confirmLabel, intro, children, onConfirm, onClose }: Props) {
  const toast = useToast();
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | undefined>();
  const [saving, setSaving] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError(undefined);
    try {
      await onConfirm(reason);
    } catch (err) {
      setError(getValidationErrors(err).reason?.[0]);
      toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open title={title} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {intro && <p className="text-sm text-gray-500">{intro}</p>}
        {children}
        <FormField label="Reason" error={error}>
          <textarea
            className="input min-h-20"
            maxLength={255}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
          />
        </FormField>
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Back</Button>
          <Button type="submit" loading={saving}>{confirmLabel}</Button>
        </div>
      </form>
    </Modal>
  );
}