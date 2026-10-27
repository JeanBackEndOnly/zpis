import PayrollTablesPage from '../../components/payrollTables/PayrollTablesPage';
import { createPayrollTableService } from '../../services/payrollTableService';

// Payroll only looks at the tables (view only): the backend has no change routes for this role
const service = createPayrollTableService('payroll');

export default function PayrollTablesView() {
  return <PayrollTablesPage service={service} readOnly />;
}