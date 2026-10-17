import { Download, FileSpreadsheet, Printer } from 'lucide-react';
import { useState } from 'react';
import { useToast } from '../../hooks/useToast';
import { downloadDtrCsv, downloadDtrPdf } from '../../lib/downloadDtr';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { printDtr } from '../../lib/printDtr';
import type { Dtr } from '../../types/attendance';
import Button from '../Button/Button';

// Print / Download PDF / Download CSV for one employee's DTR. Used by the admin and HR attendance pages.
export default function DtrActions({ dtr, disabled }: { dtr: Dtr; disabled?: boolean }) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);

  async function handlePdf() {
    setBusy(true);
    try {
      await downloadDtrPdf(dtr);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(false);
    }
  }

  function handleCsv() {
    try {
      downloadDtrCsv(dtr);
    } catch (err) {
      toast.error(getErrorMessage(err));
    }
  }

  return (
    <div className="flex flex-wrap gap-2">
      <Button variant="secondary" onClick={() => printDtr(dtr)} disabled={disabled}>
        <Printer className="h-4 w-4" />
        Print DTR
      </Button>
      <Button variant="secondary" onClick={() => void handlePdf()} disabled={disabled || busy}>
        <Download className="h-4 w-4" />
        {busy ? 'Preparing...' : 'Download PDF'}
      </Button>
      <Button variant="secondary" onClick={handleCsv} disabled={disabled}>
        <FileSpreadsheet className="h-4 w-4" />
        Download CSV
      </Button>
    </div>
  );
}