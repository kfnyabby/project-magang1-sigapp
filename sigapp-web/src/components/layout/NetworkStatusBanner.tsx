import React, { useState, useEffect } from 'react';
import { WifiOff, Wifi, X } from 'lucide-react';

export const NetworkStatusBanner: React.FC = () => {
  const [isOnline, setIsOnline] = useState<boolean>(() =>
    typeof navigator !== 'undefined' ? navigator.onLine : true
  );
  const [wasOffline, setWasOffline] = useState(false);
  const [dismissReconnected, setDismissReconnected] = useState(false);

  useEffect(() => {
    const handleOnline = () => {
      setIsOnline(true);
      setWasOffline(true);
      setDismissReconnected(false);
      // Auto-hide the "Reconnected" banner after 4 seconds
      const timer = setTimeout(() => {
        setWasOffline(false);
      }, 4000);
      return () => clearTimeout(timer);
    };

    const handleOffline = () => {
      setIsOnline(false);
      setWasOffline(false);
    };

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  if (!isOnline) {
    return (
      <div
        role="alert"
        aria-live="assertive"
        className="bg-amber-600 text-white px-4 py-2.5 text-xs font-medium flex items-center justify-between shadow-sm z-50 select-none animate-in slide-in-from-top duration-200"
      >
        <div className="flex items-center gap-2">
          <WifiOff className="w-4 h-4 flex-shrink-0 animate-pulse" />
          <span>
            <strong>Koneksi Jaringan Terputus:</strong> Anda sedang bekerja offline. Periksa sambungan kabel LAN atau Wi-Fi RS Semen Gresik.
          </span>
        </div>
      </div>
    );
  }

  if (wasOffline && !dismissReconnected) {
    return (
      <div
        role="status"
        aria-live="polite"
        className="bg-emerald-600 text-white px-4 py-2 text-xs font-medium flex items-center justify-between shadow-sm z-50 select-none animate-in slide-in-from-top duration-200"
      >
        <div className="flex items-center gap-2">
          <Wifi className="w-4 h-4 flex-shrink-0" />
          <span>Koneksi jaringan telah kembali normal. Sistem terhubung kembali ke server.</span>
        </div>
        <button
          type="button"
          onClick={() => setDismissReconnected(true)}
          className="text-white/80 hover:text-white p-0.5 rounded transition-colors"
          aria-label="Tutup notifikasi"
        >
          <X className="w-3.5 h-3.5" />
        </button>
      </div>
    );
  }

  return null;
};
