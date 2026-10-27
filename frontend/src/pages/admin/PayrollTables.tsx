import PayrollTablesPage from '../../components/payrollTables/PayrollTablesPage';
import { createPayrollTableService } from '../../services/payrollTableService';

// Created once, outside the component, so the page does not reload on every render
const service = createPayrollTableService('admin');

export default function PayrollTables() {
  return <PayrollTablesPage service={service} readOnly={false} />;
}