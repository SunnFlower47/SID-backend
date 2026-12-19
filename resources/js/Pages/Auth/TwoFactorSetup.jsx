import React, { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

export default function TwoFactorSetup({
    two_factor_enabled = false,
    enforced = false,
    grace_until = null,
    can_skip_grace = false,
    pending_setup = null,
    recovery_codes = null,
    remaining_recovery_codes = 0,
}) {
    const { flash } = usePage().props;
    const [copiedKey, setCopiedKey] = useState(false);

    const confirmForm = useForm({ code: '' });
    const enableForm = useForm({});
    const regenerateForm = useForm({});
    const disableForm = useForm({});

    const handleEnable = (e) => {
        e.preventDefault();
        enableForm.post(route('two-factor.enable'));
    };

    const handleConfirm = (e) => {
        e.preventDefault();
        confirmForm.post(route('two-factor.confirm'), {
            onFinish: () => confirmForm.reset('code'),
        });
    };

    const handleSkipGrace = () => {
        router.post(route('two-factor.skip-grace'));
    };

    const handleRegenerate = () => {
        regenerateForm.post(route('two-factor.recovery-codes.regenerate'));
    };

    const handleDisable = () => {
        disableForm.delete(route('two-factor.disable'));
    };

    const handleCopyKey = async () => {
        if (!pending_setup?.manual_key || !navigator.clipboard) {
            return;
        }
        await navigator.clipboard.writeText(pending_setup.manual_key);
        setCopiedKey(true);
        setTimeout(() => setCopiedKey(false), 2000);
    };

    const handleDownloadRecoveryCodes = () => {
        if (!Array.isArray(recovery_codes) || recovery_codes.length === 0) {
            return;
        }
        const text = [
            'KODE PEMULIHAN 2FA — SISTEM INFORMASI DESA CIBATU',
            'Simpan di tempat fisik yang aman. Setiap kode hanya berlaku 1 kali.',
            '',
            ...recovery_codes,
        ].join('\n');
        const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'recovery-codes-2fa-desa-cibatu.txt';
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <div className="min-h-screen bg-gradient-to-br from-green-50 via-blue-50 to-indigo-100 py-10 px-4 sm:px-6 lg:px-8">
            <Head title="Autentikasi Dua Faktor (2FA) - Desa Cibatu" />

            <div className="max-w-2xl mx-auto space-y-6">
                <div className="text-center">
                    <h1 className="text-2xl sm:text-3xl font-extrabold text-gray-900">
                        Autentikasi Dua Faktor (2FA)
                    </h1>
                    <p className="mt-2 text-sm text-gray-600">
                        Lindungi akun panel admin Desa Cibatu dengan aplikasi autentikator (TOTP 6 digit).
                    </p>
                </div>

                {flash?.success && (
                    <div className="bg-green-50 border border-green-200 text-green-800 rounded-2xl px-4 py-3 text-sm font-medium">
                        {flash.success}
                    </div>
                )}

                {flash?.error && (
                    <div className="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-4 py-3 text-sm font-medium">
                        {flash.error}
                    </div>
                )}

                {flash?.status && (
                    <div className="bg-blue-50 border border-blue-200 text-blue-800 rounded-2xl px-4 py-3 text-sm font-medium">
                        {flash.status}
                    </div>
                )}

                {enforced && !two_factor_enabled && (
                    <div className="bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl px-5 py-4 text-sm space-y-1">
                        <p className="font-bold">Aktivasi 2FA diwajibkan untuk seluruh pengguna panel admin.</p>
                        {grace_until && (
                            <p>
                                Batas masa tenggang akun Anda:{' '}
                                <span className="font-semibold">
                                    {new Date(grace_until).toLocaleString('id-ID')}
                                </span>
                            </p>
                        )}
                    </div>
                )}

                {Array.isArray(recovery_codes) && recovery_codes.length > 0 && (
                    <div className="bg-white rounded-3xl shadow-xl border border-amber-200 p-6 sm:p-8 space-y-4">
                        <h2 className="text-lg font-extrabold text-amber-900">
                            Simpan Kode Pemulihan Anda (Hanya Ditampilkan Sekali!)
                        </h2>
                        <p className="text-sm text-gray-600">
                            Cetak atau catat 8 kode berikut di kertas dan simpan di tempat aman. Setelah meninggalkan halaman ini, kode tidak dapat dilihat lagi.
                        </p>
                        <div className="grid grid-cols-2 gap-2.5 bg-gray-50 border border-gray-200 rounded-2xl p-4">
                            {recovery_codes.map((code) => (
                                <code key={code} className="text-center font-mono text-sm sm:text-base font-bold text-gray-900 bg-white border border-gray-100 rounded-lg py-2">
                                    {code}
                                </code>
                            ))}
                        </div>
                        <button
                            type="button"
                            onClick={handleDownloadRecoveryCodes}
                            className="px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-sm font-bold"
                        >
                            Unduh sebagai Berkas .txt
                        </button>
                    </div>
                )}

                <div className="bg-white rounded-3xl shadow-xl border border-gray-100 p-6 sm:p-8 space-y-6">
                    <div className="flex items-center justify-between border-b border-gray-100 pb-4">
                        <div>
                            <p className="text-xs font-bold uppercase tracking-wider text-gray-400">Status 2FA</p>
                            <p className="text-lg font-extrabold text-gray-900">
                                {two_factor_enabled ? 'Aktif & Terverifikasi' : 'Belum Aktif'}
                            </p>
                        </div>
                        <span className={`px-3 py-1 rounded-full text-xs font-bold ${
                            two_factor_enabled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700'
                        }`}>
                            {two_factor_enabled ? 'TERLINDUNGI' : 'NONAKTIF'}
                        </span>
                    </div>

                    {!two_factor_enabled && !pending_setup && (
                        <form onSubmit={handleEnable} className="space-y-4">
                            <p className="text-sm text-gray-600">
                                Klik tombol di bawah untuk membuat kunci rahasia dan kode QR bagi aplikasi autentikator (Google Authenticator, Microsoft Authenticator, Aegis, atau FreeOTP).
                            </p>
                            <button
                                type="submit"
                                disabled={enableForm.processing}
                                className="w-full py-3.5 px-4 bg-green-700 hover:bg-green-800 text-white font-bold rounded-xl shadow disabled:opacity-50"
                            >
                                {enableForm.processing ? 'Membuat Kunci...' : 'Mulai Aktivasi 2FA'}
                            </button>
                        </form>
                    )}

                    {!two_factor_enabled && pending_setup && (
                        <div className="space-y-6">
                            <div className="flex flex-col items-center gap-4">
                                <img
                                    src={pending_setup.qr_data_uri}
                                    alt="Kode QR Autentikasi Dua Faktor"
                                    className="w-56 h-56 border border-gray-200 rounded-2xl p-2 bg-white"
                                />
                                <div className="w-full bg-gray-50 border border-gray-200 rounded-2xl p-4 space-y-2">
                                    <p className="text-xs font-bold uppercase tracking-wider text-gray-500">
                                        Atau masukkan kunci manual berikut:
                                    </p>
                                    <div className="flex items-center justify-between gap-2">
                                        <code className="font-mono text-xs sm:text-sm break-all text-gray-900 font-semibold">
                                            {pending_setup.manual_key}
                                        </code>
                                        <button
                                            type="button"
                                            onClick={handleCopyKey}
                                            className="shrink-0 px-3 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-bold text-gray-700 hover:bg-gray-100"
                                        >
                                            {copiedKey ? 'Tersalin' : 'Salin'}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <form onSubmit={handleConfirm} className="space-y-4">
                                <div>
                                    <label htmlFor="confirm-code" className="block text-sm font-semibold text-gray-800 mb-2">
                                        Konfirmasi Kode 6 Digit dari Aplikasi Autentikator
                                    </label>
                                    <input
                                        id="confirm-code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        maxLength={6}
                                        value={confirmForm.data.code}
                                        onChange={(e) => confirmForm.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                        placeholder="000000"
                                        required
                                        className="block w-full px-4 py-3 text-center tracking-[0.5em] text-xl font-mono border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-4 focus:ring-green-100 focus:border-green-500"
                                    />
                                    {confirmForm.errors.code && (
                                        <p className="mt-2 text-sm text-red-600">{confirmForm.errors.code}</p>
                                    )}
                                </div>
                                <button
                                    type="submit"
                                    disabled={confirmForm.processing}
                                    className="w-full py-3.5 px-4 bg-green-700 hover:bg-green-800 text-white font-bold rounded-xl shadow disabled:opacity-50"
                                >
                                    {confirmForm.processing ? 'Mengonfirmasi...' : 'Konfirmasi & Aktifkan 2FA'}
                                </button>
                            </form>
                        </div>
                    )}

                    {two_factor_enabled && (
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">
                                Sisa kode pemulihan yang belum dipakai:{' '}
                                <span className="font-bold text-gray-900">{remaining_recovery_codes}</span>
                            </p>
                            <div className="flex flex-col sm:flex-row gap-3">
                                <button
                                    type="button"
                                    onClick={handleRegenerate}
                                    disabled={regenerateForm.processing}
                                    className="flex-1 py-3 px-4 bg-gray-900 hover:bg-gray-800 text-white font-bold rounded-xl text-sm disabled:opacity-50"
                                >
                                    Buat Ulang Kode Pemulihan
                                </button>
                                <button
                                    type="button"
                                    onClick={handleDisable}
                                    disabled={disableForm.processing}
                                    className="flex-1 py-3 px-4 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl text-sm disabled:opacity-50"
                                >
                                    Nonaktifkan 2FA
                                </button>
                            </div>
                        </div>
                    )}

                    <div className="pt-4 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3">
                        {can_skip_grace ? (
                            <button
                                type="button"
                                onClick={handleSkipGrace}
                                className="text-sm font-semibold text-amber-700 hover:text-amber-900 underline"
                            >
                                Lewati sementara (dalam masa tenggang)
                            </button>
                        ) : (
                            <Link
                                href={route('dashboard')}
                                className="text-sm font-semibold text-green-700 hover:text-green-900"
                            >
                                ← Kembali ke Dashboard
                            </Link>
                        )}

                        <button
                            type="button"
                            onClick={() => router.post(route('logout'))}
                            className="text-sm font-semibold text-gray-600 hover:text-gray-900"
                        >
                            Logout
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
