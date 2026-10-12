const KEY = 'auth_token';

/**
 * The login token lives in sessionStorage: it is erased when the browser tab or window is closed,
 * instead of staying on the computer for good (localStorage). The server also expires every token.
 * Storage can be blocked by the browser, so every call is wrapped.
 */
export const tokenStorage = {
  get: (): string | null => {
    try {
      return sessionStorage.getItem(KEY);
    } catch {
      return null;
    }
  },
  set: (token: string) => {
    try {
      sessionStorage.setItem(KEY, token);
    } catch {
      // storage blocked: the user will have to sign in again after a reload
    }
  },
  clear: () => {
    try {
      sessionStorage.removeItem(KEY);
    } catch {
      // nothing to clear
    }
  },
};

// Remove a token that an older version of the app left behind in localStorage
try {
  localStorage.removeItem(KEY);
} catch {
  // storage blocked
}