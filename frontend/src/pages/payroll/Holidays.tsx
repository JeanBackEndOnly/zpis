import HolidaysPage from '../../components/holidays/HolidaysPage';
import { createHolidayService } from '../../services/holidayService';

// Payroll maintains the same calendar as Admin, through /payroll/holidays
const service = createHolidayService('payroll');

export default function PayrollHolidays() {
  return <HolidaysPage service={service} />;
}