const BULAN_ID = [
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des',
];

/**
 * Format string tanggal lokal RS tanpa konversi zona waktu (PRD & AGENTS.md).
 * Contoh input: "2026-10-06 17:35" atau "2026-10-06T17:35:00"
 * Contoh output: "06 Okt 2026 17:35" atau "06 Okt 17:35"
 */
export function formatTanggalWaktu(
  dateStr?: string | null,
  includeYear = true
): string {
  if (!dateStr) return '—';

  // Format: YYYY-MM-DD HH:mm:ss atau YYYY-MM-DD
  const match = dateStr.match(
    /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/
  );

  if (!match) return dateStr;

  const year = match[1];
  const monthIdx = parseInt(match[2], 10) - 1;
  const day = match[3];
  const hour = match[4];
  const minute = match[5];

  const monthName = BULAN_ID[monthIdx] || match[2];

  if (hour !== undefined && minute !== undefined) {
    if (includeYear) {
      return `${day} ${monthName} ${year} ${hour}:${minute}`;
    }
    return `${day} ${monthName} ${hour}:${minute}`;
  }

  return `${day} ${monthName} ${year}`;
}

/**
 * Format tanggal: "06 Okt 2026"
 */
export function formatTanggal(dateStr?: string | null): string {
  if (!dateStr) return '—';
  const match = dateStr.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!match) return dateStr;

  const year = match[1];
  const monthIdx = parseInt(match[2], 10) - 1;
  const day = match[3];
  const monthName = BULAN_ID[monthIdx] || match[2];

  return `${day} ${monthName} ${year}`;
}

/**
 * Format angka ribuan dengan pemisah titik (id-ID)
 */
export function formatAngka(num?: number | null): string {
  if (num === null || num === undefined) return '0';
  return num.toLocaleString('id-ID');
}

/**
 * Format nominal Rupiah (contoh: "Rp 450.000")
 */
export function formatRupiah(num?: number | null): string {
  if (num === null || num === undefined || isNaN(num)) return '';
  return `Rp ${num.toLocaleString('id-ID')}`;
}

/**
 * Parsing input teks Rupiah menjadi angka bulat (integer) atau null
 */
export function parseRupiah(str?: string | null): number | null {
  if (!str) return null;
  const digits = str.replace(/[^\d]/g, '');
  if (!digits) return null;
  const parsed = parseInt(digits, 10);
  return isNaN(parsed) ? null : parsed;
}
