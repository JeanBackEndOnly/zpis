export interface AnnouncementFile {
  id: number;
  announcement_id: number;
  file_name: string | null;
  announcement_file: string;
  url: string | null;
  extension: string; // "pdf", "jpg", ...
}

interface AnnouncementAuthor {
  id: number;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
}

export interface Announcement {
  id: number;
  employee_id: number;
  announcement_title: string;
  announcement_description: string;
  created_at: string;
  updated_at: string;
  employee_information?: { id: number; user?: AnnouncementAuthor | null } | null;
  announcement_files: AnnouncementFile[];
}

export interface AnnouncementPayload {
  announcement_title: string;
  announcement_description: string;
  files: File[]; // new attachments
  removeFileIds: number[]; // existing attachments to delete (edit only)
}