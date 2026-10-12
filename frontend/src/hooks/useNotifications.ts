import { useCallback, useEffect, useRef, useState } from 'react';
import { getErrorMessage } from '../lib/getErrorMessage';
import { notificationService } from '../services/notificationService';
import type { AppNotification } from '../types/notification';

const POLL_MS = 60_000;

/**
 * Notifications for the signed-in user.
 * Checks the unread count every minute (and when the tab becomes visible again),
 * and loads the full list only when `load()` is called (for example when the bell is opened).
 * `onNew` is called with the number of newly arrived unread notifications.
 */
export function useNotifications(onNew?: (newCount: number) => void) {
  const [items, setItems] = useState<AppNotification[]>([]);
  const [unread, setUnread] = useState(0);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const lastUnread = useRef<number | null>(null);
  const onNewRef = useRef(onNew);

  useEffect(() => {
    onNewRef.current = onNew;
  }, [onNew]);

  const applyUnread = useCallback((count: number) => {
    if (lastUnread.current !== null && count > lastUnread.current) {
      onNewRef.current?.(count - lastUnread.current);
    }
    lastUnread.current = count;
    setUnread(count);
  }, []);

  const refreshCount = useCallback(async () => {
    try {
      const res = await notificationService.unreadCount();
      applyUnread(res.data.count);
    } catch {
      // Polling is silent: a failed check should never interrupt the user
    }
  }, [applyUnread]);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const res = await notificationService.list({ per_page: 20 });
      setItems(res.data.data);
      applyUnread(res.unread_count);
    } catch (e) {
      setError(getErrorMessage(e));
    } finally {
      setLoading(false);
    }
  }, [applyUnread]);

  useEffect(() => {
    void refreshCount();

    const timer = window.setInterval(() => void refreshCount(), POLL_MS);
    const onVisible = () => {
      if (document.visibilityState === 'visible') void refreshCount();
    };
    document.addEventListener('visibilitychange', onVisible);

    return () => {
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, [refreshCount]);

  const markRead = useCallback(
    async (id: string) => {
      const target = items.find((n) => n.id === id);
      if (!target || target.read_at) return;

      // Update the screen first, then confirm with the server
      setItems((list) => list.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n)));
      setUnread((count) => Math.max(0, count - 1));
      lastUnread.current = Math.max(0, (lastUnread.current ?? 1) - 1);

      try {
        const res = await notificationService.markRead(id);
        applyUnread(res.data.unread_count);
      } catch {
        void load();
      }
    },
    [items, applyUnread, load],
  );

  const markAllRead = useCallback(async () => {
    const now = new Date().toISOString();
    setItems((list) => list.map((n) => (n.read_at ? n : { ...n, read_at: now })));
    setUnread(0);
    lastUnread.current = 0;

    try {
      await notificationService.markAllRead();
    } catch {
      void load();
    }
  }, [load]);

  return { items, unread, loading, error, load, markRead, markAllRead };
}