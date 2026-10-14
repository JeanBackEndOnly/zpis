import { Download, Eye, FolderOpen, History, Info, Lock, Paperclip, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import Badge from '../Badge/Badge';
import Button from '../Button/Button';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { downloadBlob } from '../../lib/downloadFile';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { canPreview, ownEditableFileTypes, personnelFileTypeLabels, personnelFileTypes } from '../../lib/personnel';
import type { PersonnelFile, PersonnelFileType } from '../../types/admin/personnel';
import type { ApiResponse, ValidationErrors } from '../../types/api';

const MAX_BYTES = 5 * 1024 * 1024;
const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png'];

const labelClass = 'mb-1.5 block text-sm font-medium text-gray-700';
const iconButton = 'rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 disabled:opacity-50';

/**
 * The calls the Head and the Employee portal both provide for their OWN 201 documents.
 * (services/head/personnelFileService.ts and services/employee/personnelFileService.ts)
 */
export interface OwnDocumentsService {
  upload: (payload: { file_type: PersonnelFileType; file_name: string; file: File }) => Promise<ApiResponse<PersonnelFile>>;
  replace: (
    id: number,
    payload: { file_type: PersonnelFileType; file_name: string; file: File | null },
  ) => Promise<ApiResponse<PersonnelFile>>;
  remove: (id: number, reason: string) => Promise<ApiResponse<null>>;
  download: (id: number) => Promise<Blob>;
}

function FieldError({ message }: { message?: string }) {
  return message ? <span className="mt-1 block text-xs text-red-600">{message}</span> : null;
}

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{children || '—'}</dd>
    </div>
  );
}

function LockedBadge() {
  return (
    <span
      title="Contracts and government IDs / NBI are locked. Ask HR to change or remove them."
      className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20"
    >
      <Lock className="h-3 w-3" />
      Locked
    </span>
  );
}

/* ------------------------------------------------------------------ */
/* Add / edit form                                                     */
/* ------------------------------------------------------------------ */

function FileForm({
  service,
  existing,
  onDone,
  onCancel,
}: {
  service: OwnDocumentsService;
  existing?: PersonnelFile; // set when editing
  onDone: () => void;
  onCancel: () => void;
}) {
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);
  const editing = !!existing;

  // Adding: every type. Editing: only the types you are allowed to change.
  const types = editing ? ownEditableFileTypes : personnelFileTypes;

  const [fileType, setFileType] = useState<PersonnelFileType | ''>(existing?.file_type ?? '');
  const [fileName, setFileName] = useState(existing?.file_name ?? '');
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  const error = (key: string) => errors[key]?.[0];
  const willBeLocked = !editing && fileType !== '' && !ownEditableFileTypes.includes(fileType);

  function pick(e: ChangeEvent<HTMLInputElement>) {
    const picked = e.target.files?.[0] ?? null;
    e.target.value = '';
    if (!picked) return;

    const extension = picked.name.split('.').pop()?.toLowerCase() ?? '';
    if (!ALLOWED_EXTENSIONS.includes(extension)) {
      setFile(null);
      setErrors({ file: ['The file must be a PDF, JPG, PNG, DOC or DOCX file.'] });
      return;
    }
    if (picked.size > MAX_BYTES) {
      setFile(null);
      setErrors({ file: ['The file may not be larger than 5 MB.'] });
      return;
    }

    setErrors({});
    setFile(picked);
  }

  async function submit(e: FormEvent) {
    e.preventDefault();
    setErrors({});
    setFormError('');

    if (!fileType) {
      setErrors({ file_type: ['Please choose the type of document.'] });
      return;
    }
    if (editing && !fileName.trim()) {
      setErrors({ file_name: ['The file name is required.'] });
      return;
    }
    if (!editing && !file) {
      setErrors({ file: ['Please choose a file to upload.'] });
      return;
    }

    setSaving(true);
    try {
      const res = existing
        ? await service.replace(existing.id, { file_type: fileType, file_name: fileName, file })
        : await service.upload({ file_type: fileType, file_name: fileName, file: file! });
      toast.success(res.message);
      onDone();
    } catch (err) {
      const validation = getValidationErrors(err);
      if (Object.keys(validation).length) setErrors(validation);
      else setFormError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <form onSubmit={submit}>
      {formError && <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{formError}</p>}

      <label className="mb-4 block">
        <span className={labelClass}>Document type</span>
        <select className="input" value={fileType} onChange={(e) => setFileType(e.target.value as PersonnelFileType | '')}>
          <option value="">Select a type</option>
          {types.map((type) => (
            <option key={type} value={type}>{personnelFileTypeLabels[type]}</option>
          ))}
        </select>
        {willBeLocked && (
          <span className="mt-1 flex items-center gap-1 text-xs text-amber-700">
            <Lock className="h-3 w-3" />
            Once added, only HR can change or remove this document.
          </span>
        )}
        <FieldError message={error('file_type')} />
      </label>

      <label className="mb-4 block">
        <span className={labelClass}>File name{editing ? '' : ' (optional)'}</span>
        <input
          className="input"
          value={fileName}
          placeholder={editing ? '' : 'Defaults to the name of the uploaded file'}
          onChange={(e) => setFileName(e.target.value)}
        />
        <FieldError message={error('file_name')} />
      </label>

      <div className="mb-6">
        <span className={labelClass}>{editing ? 'Replace file (optional)' : 'File'}</span>
        <input
          ref={input}
          type="file"
          className="hidden"
          accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
          onChange={pick}
        />
        <div className="flex flex-wrap items-center gap-3">
          <Button type="button" variant="secondary" onClick={() => input.current?.click()}>
            <Paperclip className="h-4 w-4" />
            {file ? 'Change file' : editing ? 'Choose new file' : 'Choose file'}
          </Button>
          {file && (
            <span className="flex min-w-0 items-center gap-1 text-sm text-gray-700">
              <span className="truncate [overflow-wrap:anywhere]">{file.name}</span>
              <button
                type="button"
                aria-label="Remove file"
                onClick={() => setFile(null)}
                className="rounded-lg p-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
              >
                <X className="h-4 w-4" />
              </button>
            </span>
          )}
        </div>
        <p className="mt-1 text-xs text-gray-400">
          {editing
            ? `Leave empty to keep the current ${existing?.extension.toUpperCase()} file. A new file replaces it and the old one is kept as version history. `
            : ''}
          PDF, JPG, PNG, DOC or DOCX, up to 5 MB.
        </p>
        <FieldError message={error('file')} />
      </div>

      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onCancel}>Cancel</Button>
        <Button type="submit" loading={saving}>{editing ? 'Save changes' : 'Add file'}</Button>
      </div>
    </form>
  );
}

/* ------------------------------------------------------------------ */
/* View details + preview + version history                            */
/* ------------------------------------------------------------------ */

function FileViewer({
  service,
  file,
  onDownload,
  onEdit,
  onClose,
}: {
  service: OwnDocumentsService;
  file: PersonnelFile;
  onDownload: () => void;
  onEdit: (() => void) | null; // null when the document is locked
  onClose: () => void;
}) {
  const toast = useToast();
  const [url, setUrl] = useState('');
  const [loading, setLoading] = useState(canPreview(file.extension));
  const [error, setError] = useState('');
  const [busyVersion, setBusyVersion] = useState<number | null>(null);

  // Load the file for the inline preview (PDF and images only)
  useEffect(() => {
    if (!canPreview(file.extension)) return;

    let objectUrl = '';
    let cancelled = false;

    service
      .download(file.id)
      .then((blob) => {
        if (cancelled) return;
        objectUrl = URL.createObjectURL(blob);
        setUrl(objectUrl);
      })
      .catch((err) => {
        if (!cancelled) setError(getErrorMessage(err));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [service, file.id, file.extension]);

  async function downloadVersion(id: number, name: string, extension: string) {
    setBusyVersion(id);
    try {
      downloadBlob(await service.download(id), `${name}.${extension}`);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusyVersion(null);
    }
  }

  const versions = file.versions ?? [];

  return (
    <div>
      <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Item label="File name">{file.file_name}</Item>
        </div>
        <Item label="Document type">
          <span className="flex flex-wrap items-center gap-2">
            <Badge>{personnelFileTypeLabels[file.file_type]}</Badge>
            {!file.own_editable && <LockedBadge />}
          </span>
        </Item>
        <Item label="Format">{file.extension.toUpperCase()}</Item>
        <Item label="Added">{formatDate(file.created_at)}</Item>
        <Item label="Uploaded by">{file.uploader?.full_name ?? ''}</Item>
        <Item label="Last updated">{formatDate(file.updated_at)}</Item>
        <Item label="Version">{String(file.version_number ?? 1)}</Item>
      </dl>

      <div className="mt-5 overflow-hidden rounded-xl border border-gray-200 bg-gray-50">
        {!canPreview(file.extension) ? (
          <p className="px-4 py-10 text-center text-sm text-gray-500">
            A preview is not available for {file.extension.toUpperCase()} files. Download the file to open it.
          </p>
        ) : loading ? (
          <p className="px-4 py-10 text-center text-sm text-gray-400">Loading preview...</p>
        ) : error ? (
          <p className="px-4 py-10 text-center text-sm text-red-600">{error}</p>
        ) : IMAGE_EXTENSIONS.includes(file.extension) ? (
          <img src={url} alt={file.file_name} className="mx-auto max-h-[60vh] w-auto max-w-full object-contain" />
        ) : (
          <iframe src={url} title={file.file_name} className="h-[60vh] w-full bg-white" />
        )}
      </div>

      {versions.length > 0 && (
        <div className="mt-5">
          <h4 className="mb-2 flex items-center gap-2 text-sm font-semibold text-gray-900">
            <History className="h-4 w-4 text-gray-400" />
            Version history
          </h4>
          <ul className="divide-y divide-gray-100 rounded-xl border border-gray-200">
            {[...versions].reverse().map((version, index) => (
              <li key={version.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                <div className="min-w-0">
                  <p className="truncate font-medium text-gray-900">
                    Version {versions.length - index} · {version.file_name}.{version.extension}
                  </p>
                  <p className="text-xs text-gray-500">
                    {formatDate(version.created_at)}
                    {version.uploader ? ` · ${version.uploader.full_name}` : ''}
                  </p>
                </div>
                <button
                  type="button"
                  title="Download this version"
                  aria-label="Download this version"
                  disabled={busyVersion === version.id}
                  onClick={() => downloadVersion(version.id, version.file_name, version.extension)}
                  className={iconButton}
                >
                  <Download className="h-4 w-4" />
                </button>
              </li>
            ))}
          </ul>
        </div>
      )}

      <div className="mt-6 flex flex-wrap justify-end gap-2">
        <Button variant="secondary" onClick={onClose}>Close</Button>
        <Button variant={onEdit ? 'secondary' : 'primary'} onClick={onDownload}>
          <Download className="h-4 w-4" />
          Download
        </Button>
        {onEdit && (
          <Button onClick={onEdit}>
            <Pencil className="h-4 w-4" />
            Edit
          </Button>
        )}
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Documents table (Head and Employee: My 201 File)                    */
/* ------------------------------------------------------------------ */

/**
 * Own 201 documents for a Head or an Employee.
 * - Add: any document type.
 * - View / download: every document.
 * - Edit / replace / remove: only Certification, Training Certificates, Academic Credentials
 *   (TOR / diploma) and Medical Certificate. Contracts and government IDs / NBI are locked
 *   (the server enforces this too: file.own_editable).
 */
export default function OwnDocuments({
  service,
  files,
  onChanged,
  heading,
}: {
  service: OwnDocumentsService;
  files: PersonnelFile[];
  onChanged: () => void;
  heading?: ReactNode;
}) {
  const toast = useToast();

  const [tab, setTab] = useState<'' | PersonnelFileType>('');
  const [adding, setAdding] = useState(false);
  const [viewing, setViewing] = useState<PersonnelFile | null>(null);
  const [editing, setEditing] = useState<PersonnelFile | null>(null);
  const [deleting, setDeleting] = useState<PersonnelFile | null>(null);
  const [deleteReason, setDeleteReason] = useState('');
  const [deleteError, setDeleteError] = useState('');
  const [deleteLoading, setDeleteLoading] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);

  async function download(file: PersonnelFile) {
    setBusyId(file.id);
    try {
      downloadBlob(await service.download(file.id), `${file.file_name}.${file.extension}`);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusyId(null);
    }
  }

  async function confirmDelete() {
    if (!deleting) return;

    if (!deleteReason.trim()) {
      setDeleteError('Please give the reason for removing this file.');
      return;
    }

    setDeleteLoading(true);
    setDeleteError('');
    try {
      const res = await service.remove(deleting.id, deleteReason.trim());
      toast.success(res.message);
      setDeleting(null);
      onChanged();
    } catch (err) {
      setDeleteError(getErrorMessage(err));
    } finally {
      setDeleteLoading(false);
    }
  }

  const shown = tab ? files.filter((f) => f.file_type === tab) : files;
  const countOf = (type: PersonnelFileType) => files.filter((f) => f.file_type === type).length;

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-4">
        <div className="min-w-0">{heading}</div>
        <Button onClick={() => setAdding(true)}>
          <Plus className="h-4 w-4" />
          Add file
        </Button>
      </div>

      <div className="mb-4 flex items-start gap-2 rounded-xl bg-blue-50 px-4 py-3 text-sm text-blue-800">
        <Info className="mt-0.5 h-4 w-4 shrink-0" />
        <p>
          You can add any document, and view or download your own documents. You can also edit, replace or remove
          Certification, Training Certificates, Academic Credentials (TOR / diploma) and Medical Certificate
          documents. Employment contracts and government IDs / NBI are locked: please contact HR to change or remove
          them.
        </p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap gap-2 border-b border-gray-100 p-4">
          <button
            type="button"
            onClick={() => setTab('')}
            className={`flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium transition ${
              tab === '' ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
            }`}
          >
            All
            <span className={`rounded-full px-1.5 text-xs ${tab === '' ? 'bg-white/20 text-white' : 'bg-white text-gray-500'}`}>
              {files.length}
            </span>
          </button>
          {personnelFileTypes.map((type) => (
            <button
              key={type}
              type="button"
              onClick={() => setTab(type)}
              className={`flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium transition ${
                tab === type ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
              }`}
            >
              {personnelFileTypeLabels[type]}
              <span className={`rounded-full px-1.5 text-xs ${tab === type ? 'bg-white/20 text-white' : 'bg-white text-gray-500'}`}>
                {countOf(type)}
              </span>
            </button>
          ))}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">File name</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3">Format</th>
                <th className="px-4 py-3">Added</th>
                <th className="w-44 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {shown.length ? (
                shown.map((file) => (
                  <tr key={file.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="max-w-xs px-4 py-3 font-medium [overflow-wrap:anywhere]">
                      {file.file_name}
                      {(file.version_number ?? 1) > 1 && (
                        <span className="ml-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">
                          v{file.version_number}
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <Badge>{personnelFileTypeLabels[file.file_type]}</Badge>
                        {!file.own_editable && <LockedBadge />}
                      </div>
                    </td>
                    <td className="px-4 py-3 uppercase text-gray-600">{file.extension}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(file.created_at)}</td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-1">
                        <button type="button" title="View" aria-label="View" onClick={() => setViewing(file)} className={iconButton}>
                          <Eye className="h-4 w-4" />
                        </button>
                        {file.own_editable && (
                          <button type="button" title="Edit / replace" aria-label="Edit" onClick={() => setEditing(file)} className={iconButton}>
                            <Pencil className="h-4 w-4" />
                          </button>
                        )}
                        <button
                          type="button"
                          title="Download"
                          aria-label="Download"
                          disabled={busyId === file.id}
                          onClick={() => download(file)}
                          className={iconButton}
                        >
                          <Download className="h-4 w-4" />
                        </button>
                        {file.own_editable && (
                          <button
                            type="button"
                            title="Remove"
                            aria-label="Remove"
                            onClick={() => {
                              setDeleteReason('');
                              setDeleteError('');
                              setDeleting(file);
                            }}
                            className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={5} className="px-4 py-12 text-center text-gray-400">
                    <FolderOpen className="mx-auto mb-2 h-6 w-6" />
                    {tab ? 'No documents of this type yet.' : 'There are no documents in your 201 file yet. Use Add file to upload one.'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Add */}
      <Modal open={adding} title="Add file to my 201 file" onClose={() => setAdding(false)}>
        <FileForm
          service={service}
          onCancel={() => setAdding(false)}
          onDone={() => {
            setAdding(false);
            onChanged();
          }}
        />
      </Modal>

      {/* View */}
      <Modal open={viewing !== null} title="201 file document" size="lg" onClose={() => setViewing(null)}>
        {viewing && (
          <FileViewer
            service={service}
            file={viewing}
            onClose={() => setViewing(null)}
            onDownload={() => download(viewing)}
            onEdit={
              viewing.own_editable
                ? () => {
                    setEditing(viewing);
                    setViewing(null);
                  }
                : null
            }
          />
        )}
      </Modal>

      {/* Edit / replace */}
      <Modal open={editing !== null} title="Edit file" onClose={() => setEditing(null)}>
        {editing && (
          <FileForm
            key={editing.id}
            service={service}
            existing={editing}
            onCancel={() => setEditing(null)}
            onDone={() => {
              setEditing(null);
              onChanged();
            }}
          />
        )}
      </Modal>

      {/* Remove (needs a reason; the file is archived, not erased) */}
      <Modal open={deleting !== null} title="Remove file" onClose={() => setDeleting(null)}>
        <p className="text-sm text-gray-600">
          Remove <span className="font-semibold text-gray-900">{deleting?.file_name}</span> from your 201 file? The
          file is archived and the removal is logged with your reason.
        </p>
        <label className="mt-4 block">
          <span className={labelClass}>Reason for removal</span>
          <input
            className="input"
            maxLength={255}
            value={deleteReason}
            onChange={(e) => setDeleteReason(e.target.value)}
            placeholder="e.g. Uploaded the wrong file"
          />
        </label>
        {deleteError && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{deleteError}</p>}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setDeleting(null)}>Cancel</Button>
          <Button onClick={confirmDelete} loading={deleteLoading}>Remove</Button>
        </div>
      </Modal>
    </div>
  );
}