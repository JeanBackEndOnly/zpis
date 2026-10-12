import { useEffect, useRef } from 'react';

/** Minutes without any mouse, keyboard, touch or scroll activity before the user is signed out. */
const IDLE_MINUTES = Number(import.meta.env.VITE_IDLE_LOGOUT_MINUTES ?? 30);

const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'] as const;

/**
 * Signs the user out after a period of inactivity (an unattended, still-signed-in computer).
 * Only runs while `active` is true (someone is signed in).
 */
export function useIdleLogout(active: boolean, onIdle: () => void) {
  const lastActivity = useRef(0); // set when the user signs in (see the effect below)
  const onIdleRef = useRef(onIdle);

  useEffect(() => {
    onIdleRef.current = onIdle;
  });

  useEffect(() => {
    if (!active || !(IDLE_MINUTES > 0)) return;

    lastActivity.current = Date.now();
    const markActive = () => {
      lastActivity.current = Date.now();
    };
    const check = () => {
      if (Date.now() - lastActivity.current >= IDLE_MINUTES * 60_000) onIdleRef.current();
    };

    ACTIVITY_EVENTS.forEach((name) => window.addEventListener(name, markActive, { passive: true }));
    // Also check when the tab becomes visible again (a sleeping computer pauses timers)
    document.addEventListener('visibilitychange', check);
    const timer = window.setInterval(check, 30_000);

    return () => {
      ACTIVITY_EVENTS.forEach((name) => window.removeEventListener(name, markActive));
      document.removeEventListener('visibilitychange', check);
      window.clearInterval(timer);
    };
  }, [active]);
}