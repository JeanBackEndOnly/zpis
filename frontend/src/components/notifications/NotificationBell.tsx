import { Bell, Check, Clock, LogOut } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../../features/auth/useAuth';
import { useNotifications } from '../../hooks/useNotifications';
import { useToast } from '../../hooks/useToast';
import type { AppNotification } from '../../types/notification';

function timeAgo(iso: string): string {
  const seconds = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
  if (seconds < 60) return 'just now';
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes} min ago`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} hr ago`;
  const days = Math.floor(hours / 24);
  if (days < 7) return `${days} day${days === 1 ? '' : 's'} ago`;
  return new Date(iso).toLocaleDateString();
}

function NotificationIcon({ type }: { type: AppNotification['type'] }) {
  if (type === 'missed_time_in') return <Clock className="h-4 w-4" />;
  if (type === 'missed_time_out' || type === 'early_logout') return <LogOut className="h-4 w-4" />;
  return <Bell className="h-4 w-4" />;
}

// The bell in the top bar of every role. Shows attendance alerts such as missed time-in,
// missed time-out and early logout.
export default function NotificationBell() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);

  const { items, unread, loading, error, load, markRead, markAllRead } = useNotifications((newCount) => {
    toast.success(
      newCount === 1 ? 'You have a new attendance alert.' : `You have ${newCount} new attendance alerts.`,
    );
  });

  // Close when clicking outside or pressing Escape
  useEffect(() => {
    if (!open) return;

    const onClick = (event: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(event.target as Node)) setOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false);
    };

    document.addEventListener('mousedown', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onClick);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  function toggle() {
    const next = !open;
    setOpen(next);
    if (next) void load();
  }

  function handleOpenItem(item: AppNotification) {
    void markRead(item.id);

    // Admin and HR can review and correct attendance; the other roles just read the alert
    if (user?.user_role === 'admin') {
      setOpen(false);
      navigate('/admin/attendance');
    } else if (user?.user_role === 'hr') {
      setOpen(false);
      navigate('/hr/attendance');
    }
  }

  return (
    <div ref={rootRef} className="relative">
      <button
        type="button"
        onClick={toggle}
        aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
        aria-expanded={open}
        className="relative rounded-lg p-2 text-gray-600 hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-gray-300/50"
      >
        <Bell className="h-5 w-5" />
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-semibold leading-none text-white">
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>

      {open && (
        <div className="absolute right-0 z-30 mt-2 w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg">
          <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
            <p className="text-sm font-semibold text-gray-900">Notifications</p>
            {unread > 0 && (
              <button
                type="button"
                onClick={() => void markAllRead()}
                className="inline-flex items-center gap-1 text-xs font-medium text-red-700 hover:text-red-800"
              >
                <Check className="h-3.5 w-3.5" />
                Mark all as read
              </button>
            )}
          </div>

          <div className="max-h-96 overflow-y-auto">
            {loading && items.length === 0 && <p className="px-4 py-6 text-center text-sm text-gray-500">Loading...</p>}

            {error && <p className="px-4 py-6 text-center text-sm text-red-600">{error}</p>}

            {!loading && !error && items.length === 0 && (
              <p className="px-4 py-8 text-center text-sm text-gray-500">No notifications yet.</p>
            )}

            <ul className="divide-y divide-gray-100">
              {items.map((item) => {
                const isUnread = item.read_at === null;
                return (
                  <li key={item.id}>
                    <button
                      type="button"
                      onClick={() => handleOpenItem(item)}
                      className={`flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-gray-50 ${
                        isUnread ? 'bg-red-50/40' : ''
                      }`}
                    >
                      <span
                        className={`mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${
                          item.severity === 'warning' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700'
                        }`}
                      >
                        <NotificationIcon type={item.type} />
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="flex items-center justify-between gap-2">
                          <span className={`truncate text-sm ${isUnread ? 'font-semibold' : 'font-medium'} text-gray-900`}>
                            {item.title}
                          </span>
                          {isUnread && <span className="h-2 w-2 shrink-0 rounded-full bg-red-600" aria-label="Unread" />}
                        </span>
                        <span className="mt-0.5 block text-sm text-gray-600">{item.message}</span>
                        <span className="mt-1 block text-xs text-gray-400">{timeAgo(item.created_at)}</span>
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        </div>
      )}
    </div>
  );
}