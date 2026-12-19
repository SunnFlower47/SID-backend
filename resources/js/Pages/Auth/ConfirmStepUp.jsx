import React, { useEffect, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

export default function ConfirmStepUp({
    tier = 'totp',
    two_factor_enabled = false,
    timeout_seconds = 300,
}) {
    const [isFadeIn, setIsFadeIn] = useState(false);
    const [showPassword, setShowPassword] = useState(false);

    const requiresPassword = !two_factor_enabled || tier === 'strict';
    const requiresTotp = two_factor_enabled;

    const { data, setData, post, processing, errors, reset } = useForm({
        tier,
        password: '',
        code: '',
    });

    useEffect(() => {
        setIsFadeIn(true);
        return () => reset('password', 'code');
    }, []);

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('step-up.confirm'), {
            onFinish: () => reset('password', 'code'),
        });
    };

    const minutes = Math.max(1, Math.round(timeout_seconds / 60));

    return (
        <div className="min-h-screen bg-gradient-to-br from-green-50 via-blue-50 to-indigo-100 flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
            <Head title="Konfirmasi Keamanan - Desa Cibatu" />

            <div className={`max-w-md w-full space-y-8 transition-all duration-700 transform ${isFadeIn ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-8'}`}>
                <div className="text-center">
                    <h2 className="text-3xl font-extrabold text-gray-900 mb-2">
                        Konfirmasi Keamanan
                    </h2>
                    <p className="text-gray-600 text-sm">
                        {tier === 'strict'
                            ? 'Tindakan sensitif tingkat tinggi memerlukan verifikasi ulang kata sandi dan kode 2FA.'
                            : 'Masukkan verifikasi ulang untuk melanjutkan tindakan sensitif ini.'}
                    </p>
                </div>

                <div className="bg-white py-8 px-6 sm:px-8 shadow-2xl rounded-3xl border border-gray-100">
                    <form className="space-y-5" onSubmit={handleSubmit}>
                        {requiresPassword && (
                            <div>
                                <label htmlFor="stepup-password" className="block text-sm font-semibold text-gray-800 mb-2">
                                    Kata Sandi Saat Ini
                                </label>
                                <div className="relative">
                                    <input
                                        id="stepup-password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        required
                                        placeholder="Masukkan kata sandi"
                                        className="block w-full px-4 pr-16 py-3.5 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-4 focus:ring-green-100 focus:border-green-500"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((p) => !p)}
                                        className="absolute inset-y-0 right-0 pr-4 text-xs font-bold text-gray-500 hover:text-gray-800"
                                    >
                                        {showPassword ? 'Tutup' : 'Lihat'}
                                    </button>
                                </div>
                            </div>
                        )}

                        {requiresTotp && (
                            <div>
                                <label htmlFor="stepup-code" className="block text-sm font-semibold text-gray-800 mb-2">
                                    Kode Autentikator (6 Digit)
                                </label>
                                <input
                                    id="stepup-code"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                    required
                                    placeholder="000000"
                                    className="block w-full px-4 py-3.5 text-center tracking-[0.5em] text-xl font-mono border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-4 focus:ring-green-100 focus:border-green-500"
                                />
                            </div>
                        )}

                        {(errors.code || errors.password || errors.tier) && (
                            <p className="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl px-4 py-2.5">
                                {errors.code || errors.password || errors.tier}
                            </p>
                        )}

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full py-3.5 px-4 bg-gradient-to-r from-green-600 to-green-800 hover:from-green-700 hover:to-green-900 text-white font-bold rounded-xl shadow-lg disabled:opacity-50"
                        >
                            {processing ? 'Memverifikasi...' : 'Konfirmasi & Lanjutkan'}
                        </button>

                        <p className="text-xs text-center text-gray-500">
                            Konfirmasi berlaku selama {minutes} menit.
                        </p>

                        <div className="text-center pt-2 border-t border-gray-100">
                            <Link href={route('dashboard')} className="text-sm font-semibold text-gray-600 hover:text-gray-900">
                                Batal & Kembali
                            </Link>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}
