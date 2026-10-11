import {
  ChevronLeft,
  ChevronRight,
  FileText,
  Image as ImageIcon,
  Paperclip,
  Pencil,
  Plus,
  Search,
  Trash2,
  X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import Button from '../../components/Button/Button';
import FormField from '../../components/FormField/FormField';
import Modal from '../../components/Modal/Modal';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { fullName } from '../../lib/leave';
import { useAuth } from '../../features/auth/useAuth';
import { announcementService } from '../../services/head/announcementService';
import type { Announcement, AnnouncementFile } from '../../types/admin/announcement';
import type { PaginatedResponse, ValidationErrors } from '../../types/api';


const MAX_FILES = 6;
const MAX_SIZE_MB = 5;
const ALLOWED = ['pdf', 'jpg', 'jpeg', 'png'];

const formatDate = (value: string) =>
  new Date(value).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });

function FileIcon({ extension }: { extension: string }) {
  return extension === 'pdf' ? <FileText className="h-4 w-4" /> : <ImageIcon className="h-4 w-4" />;
}

export default function HeadAnnouncements() {
  const toast = useToast();
  const { user } = useAuth();

  // A Head can edit / delete only the announcements they posted (admin manages all)
  const isOwn = (row: Announcement) => row.employee_information?.user?.id === user?.id;
  const fileInput = useRef<HTMLInputElement>(null);

  const [data, setData] = useState<PaginatedResponse<Announcement> | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [loading, setLoading] = useState(true);

  // Add / edit form
  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<Announcement | null>(null);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [newFiles, setNewFiles] = useState<File[]>([]);
  const [removeIds, setRemoveIds] = useState<number[]>([]);
  const [formErrors, setFormErrors] = useState<ValidationErrors>({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  // Delete confirmation
  const [deleting, setDeleting] = useState<Announcement | null>(null);
  const [deleteLoading, setDeleteLoading] = useState(false);
  const [deleteError, setDeleteError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await announcementService.list({ page, search: debouncedSearch || undefined });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, debouncedSearch, toast]);

  useEffect(() => {
    load();
  }, [load]);

  const keptFiles: AnnouncementFile[] = (editing?.announcement_files ?? []).filter(
    (f) => !removeIds.includes(f.id),
  );
  const totalFiles = keptFiles.length + newFiles.length;

  function openCreate() {
    setEditing(null);
    setTitle('');
    setDescription('');
    setNewFiles([]);
    setRemoveIds([]);
    setFormErrors({});
    setFormError('');
    setOpen(true);
  }

  function openEdit(row: Announcement) {
    setEditing(row);
    setTitle(row.announcement_title);
    setDescription(row.announcement_description);
    setNewFiles([]);
    setRemoveIds([]);
    setFormErrors({});
    setFormError('');
    setOpen(true);
  }

  function handlePickFiles(e: ChangeEvent<HTMLInputElement>) {
    const picked = Array.from(e.target.files ?? []);
    e.target.value = ''; // allows picking the same file again
    setFormError('');

    const accepted: File[] = [];
    for (const file of picked) {
      const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
      if (!ALLOWED.includes(ext)) {
        setFormError(`${file.name}: only PDF, JPG, JPEG, or PNG files are allowed.`);
        continue;
      }
      if (file.size > MAX_SIZE_MB * 1024 * 1024) {
        setFormError(`${file.name}: a file may not exceed ${MAX_SIZE_MB} MB.`);
        continue;
      }
      accepted.push(file);
    }

    const room = MAX_FILES - totalFiles;
    if (accepted.length > room) setFormError(`You can attach at most ${MAX_FILES} files.`);
    setNewFiles((prev) => [...prev, ...accepted.slice(0, Math.max(room, 0))]);
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setFormErrors({});
    setFormError('');

    const payload = {
      announcement_title: title,
      announcement_description: description,
      files: newFiles,
      removeFileIds: removeIds,
    };

    try {
      const res = editing
        ? await announcementService.update(editing.id, payload)
        : await announcementService.create(payload);
      toast.success(res.message);
      setOpen(false);
      load();
    } catch (err) {
      const validation = getValidationErrors(err);
      if (Object.keys(validation).length) setFormErrors(validation);
      else setFormError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete() {
    if (!deleting) return;
    setDeleteLoading(true);
    setDeleteError('');
    try {
      const res = await announcementService.remove(deleting.id);
      toast.success(res.message);
      setDeleting(null);
      // If the last row on a page was deleted, go back one page
      if (data && data.data.length === 1 && page > 1) setPage((p) => p - 1);
      else load();
    } catch (err) {
      setDeleteError(getErrorMessage(err));
    } finally {
      setDeleteLoading(false);
    }
  }

  // Laravel names nested errors "announcement_files.0", show the first one found
  const fileError =
    formErrors['announcement_files']?.[0] ??
    Object.entries(formErrors).find(([key]) => key.startsWith('announcement_files.'))?.[1]?.[0];

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Announcements</h2>
          <p className="text-sm text-gray-500">{data ? `${data.total} total` : 'Loading...'}</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" />
          Add announcement
        </Button>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-center gap-3 border-b border-gray-100 p-4">
          <div className="relative w-full max-w-xs flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              className="input pl-9"
              placeholder="Search announcements"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Title</th>
                <th className="px-4 py-3">Posted by</th>
                <th className="px-4 py-3">Attachments</th>
                <th className="px-4 py-3">Date</th>
                <th className="w-32 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((row) => (
                  <tr key={row.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="max-w-md px-4 py-3">
                      <p className="truncate font-medium">{row.announcement_title}</p>
                      <p className="line-clamp-1 text-xs text-gray-500">{row.announcement_description}</p>
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {fullName(row.employee_information?.user)}
                    </td>
                    <td className="px-4 py-3">
                      {row.announcement_files.length ? (
                        <div className="flex flex-wrap gap-1">
                          {row.announcement_files.map((file) => (
                            <a
                              key={file.id}
                              href={file.url ?? '#'}
                              target="_blank"
                              rel="noreferrer"
                              title={file.file_name ?? 'Attachment'}
                              className="inline-flex max-w-40 items-center gap-1.5 rounded-lg border border-gray-200 px-2 py-1 text-xs text-gray-600 transition hover:border-red-200 hover:text-red-600"
                            >
                              <FileIcon extension={file.extension} />
                              <span className="truncate">{file.file_name ?? 'Attachment'}</span>
                            </a>
                          ))}
                        </div>
                      ) : (
                        <span className="text-gray-400">—</span>
                      )}
                    </td>
                    <td className="px-4 py-3 text-gray-600">{formatDate(row.created_at)}</td>
                    <td className="px-4 py-3">
                      {isOwn(row) && (
                        <div className="flex justify-end gap-1">
                          <button
                            onClick={() => openEdit(row)}
                            aria-label="Edit"
                            className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                          >
                            <Pencil className="h-4 w-4" />
                          </button>
                          <button
                            onClick={() => {
                              setDeleting(row);
                              setDeleteError('');
                            }}
                            aria-label="Delete"
                            className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">No records found.</td></tr>
              )}
            </tbody>
          </table>
        </div>

        {data && data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>Page {data.current_page} of {data.last_page}</span>
            <div className="flex gap-2">
              <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                <ChevronLeft className="h-4 w-4" />
                Prev
              </Button>
              <Button variant="secondary" disabled={page >= data.last_page} onClick={() => setPage((p) => p + 1)}>
                Next
                <ChevronRight className="h-4 w-4" />
              </Button>
            </div>
          </div>
        )}
      </div>

      {/* Add / Edit */}
      <Modal
        open={open}
        title={editing ? 'Edit Announcement' : 'Add Announcement'}
        size="lg"
        onClose={() => setOpen(false)}
      >
        <form onSubmit={handleSubmit}>
          {formError && (
            <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{formError}</p>
          )}

          <FormField label="Title" error={formErrors.announcement_title?.[0]}>
            <input
              className="input"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              maxLength={255}
              required
              autoComplete="off"
            />
          </FormField>

          <FormField label="Description" error={formErrors.announcement_description?.[0]}>
            <textarea
              className="input min-h-32 resize-y"
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              required
            />
          </FormField>

          <div className="mb-4">
            <div className="mb-1.5 flex items-center justify-between">
              <span className="text-sm font-medium text-gray-700">Attachments (optional)</span>
              <span className="text-xs text-gray-400">{totalFiles}/{MAX_FILES} · PDF, JPG, PNG · {MAX_SIZE_MB} MB each</span>
            </div>

            {(keptFiles.length > 0 || newFiles.length > 0) && (
              <ul className="mb-2 space-y-1.5">
                {keptFiles.map((file) => (
                  <li
                    key={`old-${file.id}`}
                    className="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm"
                  >
                    <span className="text-gray-400"><FileIcon extension={file.extension} /></span>
                    <a
                      href={file.url ?? '#'}
                      target="_blank"
                      rel="noreferrer"
                      className="min-w-0 flex-1 truncate transition hover:text-red-600"
                    >
                      {file.file_name ?? 'Attachment'}
                    </a>
                    <button
                      type="button"
                      aria-label="Remove attachment"
                      onClick={() => setRemoveIds((prev) => [...prev, file.id])}
                      className="rounded-lg p-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                    >
                      <X className="h-4 w-4" />
                    </button>
                  </li>
                ))}
                {newFiles.map((file, i) => (
                  <li
                    key={`new-${file.name}-${i}`}
                    className="flex items-center gap-2 rounded-lg border border-dashed border-red-200 bg-red-50/40 px-3 py-2 text-sm"
                  >
                    <span className="text-red-500"><Paperclip className="h-4 w-4" /></span>
                    <span className="min-w-0 flex-1 truncate">{file.name}</span>
                    <span className="text-xs text-gray-400">New</span>
                    <button
                      type="button"
                      aria-label="Remove attachment"
                      onClick={() => setNewFiles((prev) => prev.filter((_, idx) => idx !== i))}
                      className="rounded-lg p-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                    >
                      <X className="h-4 w-4" />
                    </button>
                  </li>
                ))}
              </ul>
            )}

            <input
              ref={fileInput}
              type="file"
              multiple
              accept=".pdf,.jpg,.jpeg,.png"
              className="hidden"
              onChange={handlePickFiles}
            />
            <Button
              type="button"
              variant="secondary"
              disabled={totalFiles >= MAX_FILES}
              onClick={() => fileInput.current?.click()}
            >
              <Paperclip className="h-4 w-4" />
              Add files
            </Button>
            {fileError && <span className="mt-1 block text-xs text-red-600">{fileError}</span>}
          </div>

          <div className="mt-2 flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={() => setOpen(false)}>Cancel</Button>
            <Button type="submit" loading={saving}>Save</Button>
          </div>
        </form>
      </Modal>

      {/* Delete confirmation */}
      <Modal open={deleting !== null} title="Delete Announcement" onClose={() => setDeleting(null)}>
        <div className="flex gap-4">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600">
            <Trash2 className="h-5 w-5" />
          </div>
          <p className="text-sm text-gray-600">
            Are you sure you want to delete{' '}
            <span className="font-semibold text-gray-900">{deleting?.announcement_title}</span>? It will be archived
            and no longer shown to anyone.
          </p>
        </div>
        {deleteError && (
          <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{deleteError}</p>
        )}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setDeleting(null)}>Cancel</Button>
          <Button onClick={handleDelete} loading={deleteLoading}>
            <Trash2 className="h-4 w-4" />
            Delete
          </Button>
        </div>
      </Modal>
    </div>
  );
}