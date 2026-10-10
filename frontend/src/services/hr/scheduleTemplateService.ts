import type { ScheduleTemplate, ScheduleTemplatePayload } from '../../types/admin/schedule';
import { createCrudService } from '../admin/crudService';

// HR: full CRUD on /hr/schedules
export const hrScheduleTemplateService = createCrudService<ScheduleTemplate, ScheduleTemplatePayload>('schedules', 'hr');