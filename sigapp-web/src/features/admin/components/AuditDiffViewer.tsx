import React from 'react';

interface AuditDiffViewerProps {
  nilaiLama: Record<string, unknown> | null;
  nilaiBaru: Record<string, unknown> | null;
}

const formatValue = (val: unknown): string => {
  if (val === null || val === undefined) {
    return '—';
  }
  if (typeof val === 'boolean') {
    return val ? 'true (Ya)' : 'false (Tidak)';
  }
  if (typeof val === 'object') {
    try {
      return JSON.stringify(val, null, 2);
    } catch {
      return String(val);
    }
  }
  return String(val);
};

export const AuditDiffViewer: React.FC<AuditDiffViewerProps> = ({
  nilaiLama,
  nilaiBaru,
}) => {
  const oldObj = nilaiLama && typeof nilaiLama === 'object' ? nilaiLama : {};
  const newObj = nilaiBaru && typeof nilaiBaru === 'object' ? nilaiBaru : {};

  const allKeys = Array.from(
    new Set([...Object.keys(oldObj), ...Object.keys(newObj)])
  ).sort();

  if (allKeys.length === 0) {
    return (
      <div className="p-3 text-xs text-ink-secondary bg-slate-50 rounded-control border border-border">
        Tidak ada data rincian nilai lama dan baru yang tersimpan untuk aktivitas ini.
      </div>
    );
  }

  return (
    <div className="overflow-x-auto rounded-control border border-border bg-white">
      <table className="w-full text-left text-xs border-collapse">
        <thead>
          <tr className="bg-[#F8FAFA] text-ink font-semibold border-b border-border select-none">
            <th className="py-2 px-3 w-1/4 font-mono">Field / Atribut</th>
            <th className="py-2 px-3 w-3/8 text-red-900 bg-red-50/50">Nilai Lama</th>
            <th className="py-2 px-3 w-3/8 text-emerald-900 bg-emerald-50/50">Nilai Baru</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {allKeys.map((key) => {
            const hasOld = key in oldObj;
            const hasNew = key in newObj;
            const valOld = hasOld ? oldObj[key] : undefined;
            const valNew = hasNew ? newObj[key] : undefined;

            const isChanged = JSON.stringify(valOld) !== JSON.stringify(valNew);

            return (
              <tr
                key={key}
                className={isChanged ? 'bg-amber-50/30' : 'hover:bg-slate-50/50'}
              >
                <td className="py-2 px-3 font-mono text-[11px] text-ink font-medium">
                  {key}
                  {isChanged && (
                    <span className="ml-1.5 inline-block w-1.5 h-1.5 rounded-full bg-amber-500" title="Mengalami perubahan" />
                  )}
                </td>
                <td className="py-2 px-3 font-mono text-[11px] text-red-800 bg-red-50/20 break-words max-w-[280px]">
                  {hasOld ? formatValue(valOld) : <span className="text-slate-400 italic">tidak ada</span>}
                </td>
                <td className="py-2 px-3 font-mono text-[11px] text-emerald-800 bg-emerald-50/20 break-words max-w-[280px]">
                  {hasNew ? formatValue(valNew) : <span className="text-slate-400 italic">tidak ada</span>}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
};
