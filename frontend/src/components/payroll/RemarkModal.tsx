import { useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';

interface Props {
  title: string;
  confirmLabel: string;
  label: string;
  intro?: string;
  required?: boolean;
  minLength?: number;
  maxLength?: number;
  danger?: boolean;
  onConfirm: (text: string) => Promise<void>;
  onClose: () => void;
}

/** Ask for a remark or a reason (optional or required), then run the action. Mount it only while it is open. */
export default function RemarkModal({
  title,
  confirmLabel,
  label,
  intro,
  required = false,
  minLength = 1,
  maxLength = 1000,
  danger = false,
  onConfirm,
  onClose,
}: Props) {
  const toast = useToast();
  const [text, setText] = useState('');
  const [error, setError] = useState<string | undefined>();
  const [saving, setSaving] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();

    const value = text.trim();

    if (required && value.length < minLength) {
      setError(minLength > 1 ? `Enter at least ${minLength} characters.` : 'This field is required.');
      return;
    }

    setSaving(true);
    setError(undefined);

    try {
      await onConfirm(value);
    } catch (err) {
      setError(Object.values(getValidationErrors(err))[0]?.[0]);
      toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open title={title} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {intro && <p className="text-sm text-gray-500">{intro}</p>}
        <FormField label={required ? label : `${label} (optional)`} error={error}>
          <textarea
            className="input min-h-24"
            maxLength={maxLength}
            value={text}
            onChange={(e) => setText(e.target.value)}
          />
        </FormField>
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Back
          </Button>
          <Button type="submit" variant={danger ? 'danger' : 'primary'} loading={saving}>
            {confirmLabel}
          </Button>
        </div>
      </form>
    </Modal>
  );
}