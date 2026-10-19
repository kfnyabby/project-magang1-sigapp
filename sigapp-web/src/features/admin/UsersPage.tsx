import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Plus, RefreshCw, AlertCircle, KeyRound } from 'lucide-react';
import { UserAccount } from '@/api/types';
import { adminUsersApi } from '@/api/endpoints';
import { queryKeys } from '@/lib/query-keys';
import { Badge } from '@/components/ui/Badge';
import { useToast } from '@/components/ui/Toast';
import { useAuth } from '@/context/AuthContext';
import { ApiError } from '@/api/client';
import { UserDialog } from './components/UserDialog';
import { ResetPasswordDialog } from './components/ResetPasswordDialog';

export const UsersPage: React.FC = () => {
  const queryClient = useQueryClient();
  const { success, error } = useToast();
  const { user: currentUser } = useAuth();

  const [isAddEditOpen, setIsAddEditOpen] = useState(false);
  const [userToEdit, setUserToEdit] = useState<UserAccount | null>(null);

  const [isResetPasswordOpen, setIsResetPasswordOpen] = useState(false);
  const [userToReset, setUserToReset] = useState<UserAccount | null>(null);

  // Fetch users list
  const {
    data: users = [],
    isLoading,
    isError,
    error: loadError,
    refetch,
    isFetching,
  } = useQuery<UserAccount[]>({
    queryKey: queryKeys.adminUsers.all,
    queryFn: () => adminUsersApi.list(),
  });

  // Toggle user status mutation
  const toggleStatusMutation = useMutation({
    mutationFn: ({ id, is_active }: { id: number; is_active: boolean }) =>
      adminUsersApi.updateStatus(id, is_active),
    onSuccess: (_, variables) => {
      queryClient.invalidateQueries({
        queryKey: queryKeys.adminUsers.all,
      });
      // also invalidate dropdown user options
      queryClient.invalidateQueries({
        queryKey: queryKeys.master.usersOptions,
      });
      success(`Akun berhasil ${variables.is_active ? 'diaktifkan' : 'dinonaktifkan'}.`);
    },
    onError: (err: unknown) => {
      const msg =
        err instanceof ApiError ? err.message : 'Gagal memperbarui status keaktifan akun.';
      error(msg);
    },
  });

  const handleOpenAdd = () => {
    setUserToEdit(null);
    setIsAddEditOpen(true);
  };

  const handleOpenEdit = (user: UserAccount) => {
    setUserToEdit(user);
    setIsAddEditOpen(true);
  };

  const handleOpenResetPassword = (user: UserAccount) => {
    setUserToReset(user);
    setIsResetPasswordOpen(true);
  };

  const handleToggleStatus = (targetUser: UserAccount) => {
    if (currentUser && targetUser.id === currentUser.id) {
      error('Tidak dapat menonaktifkan akun sendiri.');
      return;
    }

    const nextStatus = !targetUser.is_active;
    toggleStatusMutation.mutate({ id: targetUser.id, is_active: nextStatus });
  };

  return (
    <div className="p-8 space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-ink">Akun PIC</h1>
          <p className="text-xs text-ink-secondary mt-1">
            Manajemen akun pengguna PIC dan Admin PIC serta status keaktifan.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => refetch()}
            disabled={isFetching}
            className="flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-ink-secondary bg-white border border-border rounded-control hover:bg-slate-50 transition-colors shadow-sm disabled:opacity-50"
            title="Muat ulang data"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isFetching ? 'animate-spin' : ''}`} />
            <span>Segarkan</span>
          </button>
          <button
            type="button"
            onClick={handleOpenAdd}
            className="flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium text-white bg-teal hover:bg-teal/90 rounded-control shadow-sm transition-colors"
          >
            <Plus className="w-4 h-4" />
            <span>Tambah Pengguna</span>
          </button>
        </div>
      </div>

      {/* Users Table Card */}
      <div className="bg-white rounded-card border border-border shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center text-ink-secondary space-y-2">
            <div className="w-6 h-6 border-2 border-teal border-t-transparent rounded-full animate-spin mx-auto" />
            <p className="text-xs">Memuat daftar pengguna...</p>
          </div>
        ) : isError ? (
          <div className="p-12 text-center space-y-3">
            <AlertCircle className="w-8 h-8 text-bad mx-auto" />
            <p className="text-xs text-bad font-medium">
              Gagal memuat pengguna:{' '}
              {loadError instanceof Error ? loadError.message : 'Terjadi kesalahan sistem'}
            </p>
            <button
              type="button"
              onClick={() => refetch()}
              className="px-3.5 py-1.5 text-xs bg-white border border-border rounded-control text-ink hover:bg-slate-50 transition-colors"
            >
              Coba Lagi
            </button>
          </div>
        ) : users.length === 0 ? (
          <div className="p-12 text-center text-ink-secondary space-y-1">
            <p className="text-xs font-medium text-ink">Belum ada akun pengguna terdaftar.</p>
            <p className="text-[11px]">
              Klik tombol &ldquo;Tambah Pengguna&rdquo; untuk membuat akun PIC baru.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-table-header text-ink font-semibold border-b border-border select-none">
                  <th className="py-2.5 px-4 w-12 text-center">No</th>
                  <th className="py-2.5 px-4">Nama Lengkap</th>
                  <th className="py-2.5 px-4 font-mono">Username</th>
                  <th className="py-2.5 px-4 font-mono">No. WhatsApp</th>
                  <th className="py-2.5 px-4 text-center">Peran</th>
                  <th className="py-2.5 px-4 text-center">Status</th>
                  <th className="py-2.5 px-4 text-center w-56">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {users.map((targetUser, index) => {
                  const isSelf = Boolean(currentUser && targetUser.id === currentUser.id);

                  return (
                    <tr
                      key={targetUser.id}
                      className={`hover:bg-slate-50 transition-colors text-ink ${
                        isSelf ? 'bg-teal/[0.02]' : ''
                      }`}
                    >
                      <td className="py-2.5 px-4 text-center text-ink-secondary">
                        {index + 1}
                      </td>
                      <td className="py-2.5 px-4 font-medium">
                        <div className="flex items-center gap-1.5">
                          <span>{targetUser.name}</span>
                          {isSelf && (
                            <Badge variant="blue" className="text-[10px] py-0 px-1.5">
                              Akun Anda
                            </Badge>
                          )}
                        </div>
                      </td>
                      <td className="py-2.5 px-4 font-mono text-[11px] text-ink-secondary">
                        {targetUser.username || '-'}
                      </td>
                      <td className="py-2.5 px-4 font-mono text-[11px] text-ink">
                        {targetUser.no_whatsapp || <span className="text-ink-secondary">—</span>}
                      </td>
                      <td className="py-2.5 px-4 text-center">
                        {targetUser.role === 'admin_pic' ? (
                          <Badge variant="blue">Admin PIC</Badge>
                        ) : (
                          <span className="text-ink-secondary">PIC</span>
                        )}
                      </td>
                      <td className="py-2.5 px-4 text-center">
                        <Badge variant={targetUser.is_active ? 'ok' : 'gray'}>
                          {targetUser.is_active ? 'Aktif' : 'Nonaktif'}
                        </Badge>
                      </td>
                      <td className="py-2.5 px-4 text-center">
                        <div className="flex items-center justify-center gap-1.5">
                          {/* Ubah */}
                          <button
                            type="button"
                            onClick={() => handleOpenEdit(targetUser)}
                            className="px-2 py-1 text-[11px] font-medium text-teal hover:bg-teal/10 rounded-control transition-colors"
                          >
                            Ubah
                          </button>

                          <span className="text-slate-300">|</span>

                          {/* Reset Password */}
                          <button
                            type="button"
                            onClick={() => handleOpenResetPassword(targetUser)}
                            title="Reset password pengguna"
                            className="px-2 py-1 text-[11px] font-medium text-amber-700 hover:bg-amber-50 rounded-control transition-colors inline-flex items-center gap-1"
                          >
                            <KeyRound className="w-3 h-3" />
                            <span>Reset</span>
                          </button>

                          <span className="text-slate-300">|</span>

                          {/* Toggle Aktif / Nonaktif */}
                          <button
                            type="button"
                            onClick={() => handleToggleStatus(targetUser)}
                            disabled={isSelf || toggleStatusMutation.isPending}
                            title={
                              isSelf
                                ? 'Tidak dapat menonaktifkan akun sendiri'
                                : targetUser.is_active
                                ? 'Nonaktifkan akun'
                                : 'Aktifkan akun'
                            }
                            className={`px-2 py-1 text-[11px] font-medium rounded-control transition-colors disabled:opacity-40 disabled:hover:bg-transparent ${
                              targetUser.is_active
                                ? 'text-bad hover:bg-bad/10'
                                : 'text-ok hover:bg-ok/10'
                            }`}
                          >
                            {targetUser.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Dialog Add/Edit User */}
      <UserDialog
        isOpen={isAddEditOpen}
        onClose={() => setIsAddEditOpen(false)}
        userToEdit={userToEdit}
        currentUserId={currentUser?.id}
        onSuccess={() => {
          queryClient.invalidateQueries({ queryKey: queryKeys.adminUsers.all });
          queryClient.invalidateQueries({ queryKey: queryKeys.master.usersOptions });
        }}
      />

      {/* Dialog Reset Password */}
      <ResetPasswordDialog
        isOpen={isResetPasswordOpen}
        onClose={() => setIsResetPasswordOpen(false)}
        user={userToReset}
      />
    </div>
  );
};
