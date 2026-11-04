import AllPayslipsPage from '../../components/payslip/AllPayslipsPage';
import { adminPayslipService } from '../../services/admin/payslipService';

// All Payslips for Admin (payroll step A6). Search any employee's payslip, released and draft.
// Open, download and print. Every view is logged with who opened whose payslip.
export default function AllPayslips() {
  return (
    <AllPayslipsPage
      service={adminPayslipService}
      includeDrafts
      description="Released and draft payslips of every employee. Every payslip you open, download or print is recorded."
    />
  );
}