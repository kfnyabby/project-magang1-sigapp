import React, { createContext, useContext, useState, useEffect, useCallback } from 'react';
import { User, AuthLoginResponse, AuthMeResponse } from '@/api/types';
import { apiClient, UnauthorizedError } from '@/api/client';
import {
  getToken,
  setToken as saveToken,
  clearAuthSession,
  getStoredUser,
  setStoredUser,
} from '@/lib/auth';

interface AuthContextType {
  user: User | null;
  token: string | null;
  isLoading: boolean;
  login: (credentials: { username: string; password: string }) => Promise<void>;
  logout: () => Promise<void>;
  setUser: (user: User | null) => void;
}

function extractUserFromResponse(response: unknown): User | null {
  if (!response || typeof response !== 'object') {
    return null;
  }
  const obj = response as Record<string, unknown>;
  if (obj.user && typeof obj.user === 'object') {
    const inner = obj.user as Record<string, unknown>;
    if (inner.id && inner.role) {
      return inner as unknown as User;
    }
  }
  if (obj.id && obj.role) {
    return obj as unknown as User;
  }
  return null;
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({
  children,
}) => {
  const [token, setTokenState] = useState<string | null>(() => getToken());
  const [user, setUserState] = useState<User | null>(() => getStoredUser());
  const [isLoading, setIsLoading] = useState<boolean>(true);

  const fetchCurrentUser = useCallback(async () => {
    const currentToken = getToken();
    if (!currentToken) {
      setUserState(null);
      setIsLoading(false);
      return;
    }

    try {
      const response = await apiClient.get<AuthMeResponse>('/auth/me');
      const currentUser = extractUserFromResponse(response);
      if (currentUser) {
        setUserState(currentUser);
        setStoredUser(currentUser);
      }
    } catch (err) {
      if (err instanceof UnauthorizedError) {
        clearAuthSession();
        setTokenState(null);
        setUserState(null);
      }
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchCurrentUser();
  }, [fetchCurrentUser]);

  const login = async ({
    username,
    password,
  }: {
    username: string;
    password: string;
  }): Promise<void> => {
    const res = await apiClient.post<AuthLoginResponse>('/auth/login', {
      username,
      password,
    });

    saveToken(res.token);
    setTokenState(res.token);

    // Langsung terapkan user dari response login
    const loginUser = extractUserFromResponse(res) || res.user;
    if (loginUser) {
      setUserState(loginUser);
      setStoredUser(loginUser);
    }

    // Ambil detail pengguna dari /auth/me untuk konfirmasi profil
    try {
      const meRes = await apiClient.get<AuthMeResponse>('/auth/me');
      const currentUser = extractUserFromResponse(meRes) || loginUser;
      if (currentUser) {
        setUserState(currentUser);
        setStoredUser(currentUser);
      }
    } catch {
      // Jika /auth/me gagal namun login sukses, pertahankan loginUser
      if (loginUser) {
        setUserState(loginUser);
        setStoredUser(loginUser);
      }
    }
  };

  const logout = async (): Promise<void> => {
    try {
      if (getToken()) {
        await apiClient.post('/auth/logout');
      }
    } catch {
      // Ignore network errors on logout
    } finally {
      clearAuthSession();
      setTokenState(null);
      setUserState(null);
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        token,
        isLoading,
        login,
        logout,
        setUser: setUserState,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = (): AuthContextType => {
  const context = useContext(AuthContext);
  if (!context) {
    return {
      user: getStoredUser(),
      token: getToken(),
      isLoading: false,
      login: async () => {},
      logout: async () => {},
      setUser: () => {},
    };
  }
  return context;
};
