import AllPayslipsPage from '../../components/payslip/AllPayslipsPage';
import { payrollPayslipService } from '../../services/payroll/payslipService';

// All Payslips for Payroll (payroll step P9). Search any employee's payslip, released and draft.
// Batch generate the drafts of a period, reprint, open, download and print. Views and reprints are logged.
export default function AllPayslips() {
  return (
    <AllPayslipsPage
      service={payrollPayslipService}
      includeDrafts
      description="Released and draft payslips of every employee. Generate the drafts of a computed period, then reprint, download or print any payslip. Every view and reprint is recorded."
    />
  );
}