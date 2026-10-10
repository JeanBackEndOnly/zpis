// A shift the logged-in user works (a schedule template)
export interface MyShift {
  id: number;
  schedule_name: string;
  shift: string; // Day, Mid or Night
  schedule_from: string; // "HH:mm"
  schedule_to: string; // "HH:mm"
  time: string; // "8:00 AM - 5:00 PM"
}

export interface MyScheduleDay {
  date: string; // "YYYY-MM-DD"
  shift: MyShift | null; // null = OFF
}

// Shape returned by GET /hr/my-schedule
export interface MySchedule {
  date_from: string;
  date_to: string;
  has_profile: boolean; // false when no Employment Details are saved yet
  days: MyScheduleDay[];
}