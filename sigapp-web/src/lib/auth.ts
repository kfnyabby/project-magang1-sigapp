import { User } from '@/api/types';

const TOKEN_KEY = 'sigapp_token';
const USER_KEY = 'sigapp_user';

export const getToken = (): string | null => {
  return sessionStorage.getItem(TOKEN_KEY);
};

export const setToken = (token: string): void => {
  sessionStorage.setItem(TOKEN_KEY, token);
};

export const removeToken = (): void => {
  sessionStorage.removeItem(TOKEN_KEY);
};

export const getStoredUser = (): User | null => {
  const raw = sessionStorage.getItem(USER_KEY);
  if (!raw || raw === 'undefined' || raw === 'null') return null;
  try {
    const parsed = JSON.parse(raw);
    if (parsed && typeof parsed === 'object' && parsed.role) {
      return parsed as User;
    }
    return null;
  } catch {
    return null;
  }
};

export const setStoredUser = (user: User | null | undefined): void => {
  if (!user || !user.role) {
    sessionStorage.removeItem(USER_KEY);
    return;
  }
  sessionStorage.setItem(USER_KEY, JSON.stringify(user));
};

export const removeStoredUser = (): void => {
  sessionStorage.removeItem(USER_KEY);
};

export const clearAuthSession = (): void => {
  removeToken();
  removeStoredUser();
};
