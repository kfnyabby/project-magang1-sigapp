import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { getToken, getStoredUser, setToken, setStoredUser, clearAuthSession } from '@/lib/auth';
import { buildQueryString } from '@/api/endpoints';

describe('Privacy and Compliance Tests', () => {
  it('storage: tidak pernah menyimpan data rahasia pasien di localStorage atau sessionStorage selain token/akun', () => {
    localStorage.clear();
    sessionStorage.clear();

    // Authenticate user
    setToken('sample-jwt-token');
    setStoredUser({ id: 1, name: 'Admin PIC', role: 'admin_pic' });

    // Verify localStorage remains completely empty
    expect(localStorage.length).toBe(0);

    // Verify sessionStorage only contains authorized keys
    const allowedKeys = new Set(['sigapp_token', 'sigapp_user']);
    for (let i = 0; i < sessionStorage.length; i++) {
      const key = sessionStorage.key(i);
      expect(allowedKeys.has(key!)).toBe(true);
    }

    // Verify stored user object contains only id, name, and role (no RM, SEP, or medical records)
    const stored = getStoredUser();
    expect(stored).toEqual({
      id: 1,
      name: 'Admin PIC',
      role: 'admin_pic',
    });
    expect(stored).not.toHaveProperty('no_rm');
    expect(stored).not.toHaveProperty('nama_pasien');
    expect(stored).not.toHaveProperty('no_sep');

    // Clean session
    clearAuthSession();
    expect(getToken()).toBeNull();
    expect(getStoredUser()).toBeNull();
  });

  it('URL query string: tidak menyertakan data sensitif pasien selain filter pencarian/id', () => {
    // Permitted filter parameters in query string
    const permittedQueryKeys = new Set([
      'tanggal_dari',
      'tanggal_sampai',
      'jenis_layanan_id',
      'potensi_pending_id',
      'sub_kategori_id',
      'status_klaim_id',
      'status_kendala_id',
      'pic_id',
      'sep_jenis',
      'sep_bersama',
      'belum_diisi',
      'peran_gabung',
      'kelompok_id',
      'q',
      'page',
      'per_page',
      'bulan',
      'dari',
      'sampai',
      'entitas',
      'aksi',
      'user_id',
    ]);

    const activeFilterPayload = {
      tanggal_dari: '2026-10-01',
      tanggal_sampai: '2026-10-19',
      potensi_pending_id: '1',
      page: 1,
      q: 'kontrol',
    };

    const qs = buildQueryString(activeFilterPayload);
    const searchParams = new URLSearchParams(qs);

    searchParams.forEach((_, key) => {
      expect(permittedQueryKeys.has(key)).toBe(true);
    });

    // Sensitive patient attributes must NEVER be placed in URL query strings
    expect(searchParams.has('nama_pasien')).toBe(false);
    expect(searchParams.has('no_rm')).toBe(false);
    expect(searchParams.has('no_sep')).toBe(false);
    expect(searchParams.has('nik')).toBe(false);
  });

  it('source code: tidak terdapat penggunaan console.log pada kode sumber aplikasi (src/)', () => {
    const srcDir = path.resolve(__dirname, '..');

    const getFilesRecursively = (dir: string): string[] => {
      let results: string[] = [];
      const list = fs.readdirSync(dir);
      for (const file of list) {
        const fullPath = path.join(dir, file);
        const stat = fs.statSync(fullPath);
        if (stat && stat.isDirectory()) {
          if (!fullPath.includes('node_modules') && !fullPath.includes('dist')) {
            results = results.concat(getFilesRecursively(fullPath));
          }
        } else if (file.endsWith('.ts') || file.endsWith('.tsx')) {
          // Exclude test files
          if (!file.includes('.test.') && !file.includes('.spec.')) {
            results.push(fullPath);
          }
        }
      }
      return results;
    };

    const sourceFiles = getFilesRecursively(srcDir);
    expect(sourceFiles.length).toBeGreaterThan(0);

    const violations: { file: string; line: number; content: string }[] = [];

    for (const file of sourceFiles) {
      const content = fs.readFileSync(file, 'utf-8');
      const lines = content.split('\n');
      lines.forEach((line, idx) => {
        if (line.includes('console.log(')) {
          violations.push({
            file: path.relative(srcDir, file),
            line: idx + 1,
            content: line.trim(),
          });
        }
      });
    }

    expect(
      violations,
      `Ditemukan console.log pada kode produksi: ${JSON.stringify(violations, null, 2)}`
    ).toEqual([]);
  });

  it('WhatsApp privacy: tidak menyusun pesan WhatsApp dari field pasien (nama_pasien, no_rm, no_sep, id_kunjungan_simrs)', () => {
    const srcDir = path.resolve(__dirname, '..');

    const getFilesRecursively = (dir: string): string[] => {
      let results: string[] = [];
      const list = fs.readdirSync(dir);
      for (const file of list) {
        const fullPath = path.join(dir, file);
        const stat = fs.statSync(fullPath);
        if (stat && stat.isDirectory()) {
          if (!fullPath.includes('node_modules') && !fullPath.includes('dist')) {
            results = results.concat(getFilesRecursively(fullPath));
          }
        } else if (file.endsWith('.ts') || file.endsWith('.tsx')) {
          if (!file.includes('.test.') && !file.includes('.spec.')) {
            results.push(fullPath);
          }
        }
      }
      return results;
    };

    const sourceFiles = getFilesRecursively(srcDir);
    const violations: { file: string; line: number; content: string }[] = [];

    const patientFields = ['nama_pasien', 'no_rm', 'no_sep', 'id_kunjungan_simrs'];

    for (const file of sourceFiles) {
      const content = fs.readFileSync(file, 'utf-8');
      const lines = content.split('\n');

      lines.forEach((line, idx) => {
        // Cek jika baris memanggil buildPicMessage atau menyusun wa.me dengan field pasien
        if (line.includes('buildPicMessage') || line.includes('wa.me')) {
          for (const field of patientFields) {
            if (line.includes(field)) {
              violations.push({
                file: path.relative(srcDir, file),
                line: idx + 1,
                content: line.trim(),
              });
            }
          }
        }
      });
    }

    expect(
      violations,
      `Ditemukan kebocoran data pasien pada pemanggilan WhatsApp: ${JSON.stringify(violations, null, 2)}`
    ).toEqual([]);
  });
});

