import AllPayslipsPage from '../../components/payslip/AllPayslipsPage';
import { hrPayslipService } from '../../services/hr/payslipService';

// All Payslips for HR (payroll step H2). Search any employee's RELEASED payslip, open, download and print.
// Draft payslips stay with Payroll and Admin. Every view is logged with who opened whose payslip.
export default function AllPayslips() {
  return (
    <AllPayslipsPage
      service={hrPayslipService}
      includeDrafts={false}
      description="Released payslips of every employee. Draft payslips stay with Payroll and Admin. Every payslip you open, download or print is recorded."
    />
  );
}