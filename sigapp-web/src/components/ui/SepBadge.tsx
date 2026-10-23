import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Badge } from '@/components/ui/Badge';
import { SepOverrideDialog } from '@/features/kunjungan/SepOverrideDialog';
import { Kunjungan } from '@/api/types';
import { queryKeys } from '@/lib/query-keys';
import { formatTanggalWaktu } from '@/lib/format';
import { cn } from '@/lib/utils';

export type SepBadgeKunjungan = {
  id?: number;
  version?: number;
  sep_efektif?: 'valid' | 'rawat_inap' | 'tidak_valid' | 'batal' | string | null;
  sep_jenis?: 'valid' | 'rawat_inap' | 'tidak_valid' | 'batal' | string | null;
  sep_valid?: boolean;
  sep_ditandai?: boolean;
  sep_override?: {
    status: string;
    alasan: string;
    oleh?: string | null;
    pada?: string | null;
  } | null;
  sep_bersama?: { jumlah_kunjungan: number } | null;
};

export interface SepBadgeProps {
  kunjungan?: SepBadgeKunjungan | null;
  // Alternative direct values (e.g. for import preview or lightweight tables):
  sepEfektif?: 'valid' | 'rawat_inap' | 'tidak_valid' | 'batal' | string | null;
  sepDitandai?: boolean;
  sepOverride?: {
    status: string;
    alasan: string;
    oleh?: string | null;
    pada?: string | null;
  } | null;
  isBersama?: boolean;
  jumlahBersama?: number;
  showBersama?: boolean;
  showActions?: boolean;
  onTandai?: () => void;
  onUbahBatalkan?: () => void;
  onOverrideSuccess?: (updated: unknown) => void;
  className?: string;
}

const resolveSepEfektif = (
  kunjungan?: SepBadgeKunjungan | null,
  directSepEfektif?: string | null
): 'valid' | 'rawat_inap' | 'batal' | 'tidak_valid' => {
  if (directSepEfektif) {
    return directSepEfektif as 'valid' | 'rawat_inap' | 'batal' | 'tidak_valid';
  }
  if (kunjungan?.sep_efektif) {
    return kunjungan.sep_efektif as 'valid' | 'rawat_inap' | 'batal' | 'tidak_valid';
  }
  if (kunjungan?.sep_jenis) {
    return kunjungan.sep_jenis as 'valid' | 'rawat_inap' | 'batal' | 'tidak_valid';
  }
  return 'tidak_valid';
};

export const SepBadge: React.FC<SepBadgeProps> = ({
  kunjungan,
  sepEfektif,
  sepDitandai,
  sepOverride,
  isBersama: directIsBersama,
  jumlahBersama: directJumlahBersama,
  showBersama = true,
  showActions = true,
  onTandai,
  onUbahBatalkan,
  onOverrideSuccess,
  className,
}) => {
  const queryClient = useQueryClient();
  const [isOverrideModalOpen, setIsOverrideModalOpen] = useState(false);

  const effective = resolveSepEfektif(kunjungan, sepEfektif);
  const override = kunjungan?.sep_override ?? sepOverride ?? null;
  const isDitandai = Boolean(kunjungan?.sep_ditandai ?? sepDitandai ?? Boolean(override));

  // Determine label & badge variant
  let baseLabel = 'Tidak valid';
  let variant: 'ok' | 'inap' | 'bad' | 'gray' = 'bad';

  switch (effective) {
    case 'valid':
      baseLabel = 'Valid';
      variant = 'ok';
      break;
    case 'rawat_inap':
      baseLabel = 'Rawat inap';
      variant = 'inap';
      break;
    case 'batal':
      baseLabel = 'Batal';
      variant = 'gray';
      break;
    case 'tidak_valid':
    default:
      baseLabel = 'Tidak valid';
      variant = 'bad';
      break;
  }

  let displayLabel = baseLabel;
  if (isDitandai) {
    if (override?.status === 'valid_manual' || effective === 'valid') {
      displayLabel = `${baseLabel} · manual`;
    } else {
      displayLabel = `${baseLabel} · ditandai`;
    }
  }

  // Tooltip from sep_override (alasan, oleh, waktu)
  const tooltip = isDitandai && override
    ? `Alasan: ${override.alasan || '-'}\nOleh: ${override.oleh || 'PIC'}\nWaktu: ${override.pada ? formatTanggalWaktu(override.pada) : '-'}`
    : undefined;

  // SEP Bersama calculation
  const isBersama = directIsBersama ?? ((kunjungan?.sep_bersama?.jumlah_kunjungan ?? 0) > 1);
  const bersamaCount = directJumlahBersama ?? (kunjungan?.sep_bersama?.jumlah_kunjungan ?? 0);

  const handleOpenTandai = (e: React.MouseEvent) => {
    e.stopPropagation();
    if (onTandai) {
      onTandai();
    } else if (kunjungan) {
      setIsOverrideModalOpen(true);
    }
  };

  const handleOpenUbahBatalkan = (e: React.MouseEvent) => {
    e.stopPropagation();
    if (onUbahBatalkan) {
      onUbahBatalkan();
    } else if (kunjungan) {
      setIsOverrideModalOpen(true);
    }
  };

  const handleOverrideSuccess = (updated: unknown) => {
    queryClient.invalidateQueries({ queryKey: queryKeys.kunjungan.all });
    onOverrideSuccess?.(updated);
  };

  const canShowAction = showActions && Boolean(kunjungan || onTandai || onUbahBatalkan);

  return (
    <div className={cn('inline-flex flex-col items-start gap-1', className)}>
      <div className="flex flex-wrap items-center gap-1.5">
        <Badge
          variant={variant}
          title={tooltip}
          aria-label={tooltip ? `${displayLabel}. ${tooltip}` : displayLabel}
          className={cn(isDitandai && 'border border-current/25 cursor-help')}
        >
          {displayLabel}
        </Badge>

        {showBersama && isBersama && (
          <Badge variant="blue">
            SEP bersama ({bersamaCount})
          </Badge>
        )}
      </div>

      {canShowAction && (
        <div className="text-[11px] font-semibold">
          {isDitandai ? (
            <button
              type="button"
              onClick={handleOpenUbahBatalkan}
              className="text-teal hover:text-teal-hover hover:underline focus:outline-none"
            >
              Ubah/Batalkan
            </button>
          ) : effective === 'tidak_valid' ? (
            <button
              type="button"
              onClick={handleOpenTandai}
              className="text-teal hover:text-teal-hover hover:underline focus:outline-none"
            >
              Tandai
            </button>
          ) : null}
        </div>
      )}

      {/* Internal modal if invoked without external dialog control */}
      {isOverrideModalOpen && kunjungan && (
        <SepOverrideDialog
          isOpen={isOverrideModalOpen}
          onClose={() => setIsOverrideModalOpen(false)}
          kunjungan={kunjungan as unknown as Kunjungan}
          onSuccess={handleOverrideSuccess}
        />
      )}
    </div>
  );
};
