import HolidaysPage from '../../components/holidays/HolidaysPage';
import { createHolidayService } from '../../services/holidayService';

// Created once, outside the component, so the page does not reload on every render
const service = createHolidayService('admin');

export default function Holidays() {
  return <HolidaysPage service={service} />;
}