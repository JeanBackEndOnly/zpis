import { createScheduleBatchService } from '../admin/scheduleBatchService';

// HR: head schedule requests on /hr/schedule-batches
export const hrScheduleBatchService = createScheduleBatchService('hr');