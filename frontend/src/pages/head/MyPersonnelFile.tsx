import { Download, Eye, FolderOpen, History, Info, Lock, Paperclip, Plus, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import Badge from '../../components/Badge/Badge';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { downloadBlob } from '../../lib/downloadFile';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { fullName, initials } from '../../lib/leave';
import { canPreview, isProtectedType, personnelFileTypeLabels, personnelFileTypes } from '../../lib/personnel';
import { personnelFileService } from '../../services/head/personnelFileService';
import type { PersonnelEmployee, PersonnelFile, PersonnelFileType } from '../../types/admin/personnel';
import type { ValidationErrors } from '../../types/api';

const MAX_BYTES = 5 * 1024 * 1024;
const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png'];

const labelClass = 'mb-1.5 block text-sm font-medium text-gray-700';

function FieldError({ message }: { message?: string }) {
  return message ? <span className="mt-1 block text-xs text-red-600">{message}</span> : null;
}

const iconButton = 'rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 disabled:opacity-50';

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{children}</dd>
    </div>
  );
}

function ProtectedBadge() {
  return (
    <span
      title="Contracts, TOR, NBI and medical documents are protected. Only an admin can remove them."
      className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20"
    >
      <Lock className="h-3 w-3" />
      Protected
    </span>
  );
}

/* ------------------------------------------------------------------ */
/* Add file form                                                       */
/* ------------------------------------------------------------------ */

function AddFileForm({ onDone, onCancel }: { onDone: () => void; onCancel: () => void }) {
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);

  const [fileType, setFileType] = useState<PersonnelFileType | ''>('');
  const [fileName, setFileName] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  const error = (key: string) => errors[key]?.[0];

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
    if (!file) {
      setErrors({ file: ['Please choose a file to upload.'] });
      return;
    }

    setSaving(true);
    try {
      const res = await personnelFileService.upload({ file_type: fileType, file_name: fileName, file });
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
          {personnelFileTypes.map((type) => (
            <option key={type} value={type}>{personnelFileTypeLabels[type]}</option>
          ))}
        </select>
        {isProtectedType(fileType) && (
          <span className="mt-1 flex items-center gap-1 text-xs text-amber-700">
            <Lock className="h-3 w-3" />
            Protected document: once added, only an admin can remove it.
          </span>
        )}
        <FieldError message={error('file_type')} />
      </label>

      <label className="mb-4 block">
        <span className={labelClass}>File name (optional)</span>
        <input
          className="input"
          value={fileName}
          placeholder="Defaults to the name of the uploaded file"
          onChange={(e) => setFileName(e.target.value)}
        />
        <FieldError message={error('file_name')} />
      </label>

      <div className="mb-6">
        <span className={labelClass}>File</span>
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
            {file ? 'Change file' : 'Choose file'}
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
        <p className="mt-1 text-xs text-gray-400">PDF, JPG, PNG, DOC or DOCX, up to 5 MB.</p>
        <FieldError message={error('file')} />
      </div>

      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onCancel}>Cancel</Button>
        <Button type="submit" loading={saving}>Add file</Button>
      </div>
    </form>
  );
}

/* ------------------------------------------------------------------ */
/* View details + preview + version history (read only)                */
/* ------------------------------------------------------------------ */

function FileViewer({
  file,
  onDownload,
  onClose,
}: {
  file: PersonnelFile;
  onDownload: () => void;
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

    personnelFileService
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
  }, [file.id, file.extension]);

  async function downloadVersion(id: number, name: string, extension: string) {
    setBusyVersion(id);
    try {
      downloadBlob(await personnelFileService.download(id), `${name}.${extension}`);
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
            {file.is_protected && <ProtectedBadge />}
          </span>
        </Item>
        <Item label="Format">{file.extension.toUpperCase()}</Item>
        <Item label="Added">{formatDate(file.created_at)}</Item>
        <Item label="Uploaded by">{file.uploader?.full_name ?? '—'}</Item>
        <Item label="Last updated">{formatDate(file.updated_at)}</Item>
        <Item label="Version">{file.version_number ?? 1}</Item>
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
        <Button onClick={onDownload}>
          <Download className="h-4 w-4" />
          Download
        </Button>
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

// Head > My 201 File: the Head's own documents (view, download and add; HR keeps edit / replace / remove)
export default function MyPersonnelFile() {
  const toast = useToast();

  const [employee, setEmployee] = useState<PersonnelEmployee | null>(null);
  const [files, setFiles] = useState<PersonnelFile[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [tab, setTab] = useState<'' | PersonnelFileType>('');
  const [adding, setAdding] = useState(false);
  const [viewing, setViewing] = useState<PersonnelFile | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await personnelFileService.mine();
      setEmployee(res.data.employee);
      setFiles(res.data.files);
      setError('');
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  async function download(file: PersonnelFile) {
    setBusyId(file.id);
    try {
      const blob = await personnelFileService.download(file.id);
      downloadBlob(blob, `${file.file_name}.${file.extension}`);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusyId(null);
    }
  }

  const shown = tab ? files.filter((f) => f.file_type === tab) : files;
  const countOf = (type: PersonnelFileType) => files.filter((f) => f.file_type === type).length;

  if (loading) return <p className="py-10 text-center text-gray-400">Loading...</p>;

  if (error || !employee) {
    return (
      <div>
        <h2 className="text-2xl font-semibold tracking-tight">My 201 File</h2>
        <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
          {error || 'Your 201 file could not be found.'}
        </p>
      </div>
    );
  }

  return (
    <div className="overflow-x-clip">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div className="flex min-w-0 items-center gap-4">
          <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-red-100 text-sm font-semibold text-red-700">
            {initials(employee.user)}
          </div>
          <div className="min-w-0">
            <h2 className="truncate text-2xl font-semibold tracking-tight">My 201 File</h2>
            <p className="truncate text-sm text-gray-500">
              {fullName(employee.user)} · {employee.employment_id} · {employee.department?.department_name ?? '—'}
              {employee.unit_section ? ` · ${employee.unit_section.unit_section_name}` : ''}
              {employee.position ? ` · ${employee.position.position_title}` : ''}
            </p>
          </div>
        </div>
        <Button onClick={() => setAdding(true)}>
          <Plus className="h-4 w-4" />
          Add file
        </Button>
      </div>

      <div className="mb-4 flex items-start gap-2 rounded-xl bg-blue-50 px-4 py-3 text-sm text-blue-800">
        <Info className="mt-0.5 h-4 w-4 shrink-0" />
        <p>
          You can view, download and add your own documents. To replace, correct or remove a document, please contact
          HR.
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
                <th className="w-28 px-4 py-3" />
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
                        {file.is_protected && <ProtectedBadge />}
                      </div>
                    </td>
                    <td className="px-4 py-3 uppercase text-gray-600">{file.extension}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(file.created_at)}</td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-1">
                        <button type="button" title="View" aria-label="View" onClick={() => setViewing(file)} className={iconButton}>
                          <Eye className="h-4 w-4" />
                        </button>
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
        <AddFileForm
          onCancel={() => setAdding(false)}
          onDone={() => {
            setAdding(false);
            load();
          }}
        />
      </Modal>

      {/* View */}
      <Modal open={viewing !== null} title="201 file document" size="lg" onClose={() => setViewing(null)}>
        {viewing && (
          <FileViewer file={viewing} onClose={() => setViewing(null)} onDownload={() => download(viewing)} />
        )}
      </Modal>
    </div>
  );
}