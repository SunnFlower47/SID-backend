import React, { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';

export default function TwoFactorChallenge({ remaining_recovery_codes = 0 }) {
    const [isFadeIn, setIsFadeIn] = useState(false);
    const [useRecovery, setUseRecovery] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        recovery_code: '',
    });

    useEffect(() => {
        setIsFadeIn(true);
        return () => reset('code', 'recovery_code');
    }, []);

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('two-factor.verify'), {
            onFinish: () => reset('code', 'recovery_code'),
        });
    };

    const toggleMode = () => {
        reset('code', 'recovery_code');
        setUseRecovery((prev) => !prev);
    };

    const handleLogout = () => {
        router.post(route('logout'));
    };

    return (
        <div className="min-h-screen bg-gradient-to-br from-green-50 via-blue-50 to-indigo-100 flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
            <Head title="Verifikasi Dua Faktor - Desa Cibatu" />

            <div className={`max-w-md w-full space-y-8 transition-all duration-700 transform ${isFadeIn ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-8'}`}>
                <div className="flex justify-center mb-4">
                    <div className="bg-white p-4 rounded-2xl shadow-lg border border-gray-100">
                        <img
                            src="/assets/images/logo-desa-cibatu.png"
                            alt="Logo Desa Cibatu"
                            className="h-16 w-16 mx-auto"
                        />
                    </div>
                </div>

                <div className="text-center mb-8">
                    <h2 className="text-3xl font-extrabold text-gray-900 mb-2">Verifikasi Dua Faktor</h2>
                    <p className="text-gray-600 text-sm sm:text-base">
                        {useRecovery
                            ? 'Masukkan salah satu kode pemulihan sekali pakai Anda.'
                            : 'Masukkan 6 digit kode dari aplikasi autentikator Anda.'}
                    </p>
                </div>

                <div className="bg-white py-8 px-6 sm:px-8 shadow-2xl rounded-2xl sm:rounded-3xl border border-gray-100">
                    <form className="space-y-6" onSubmit={handleSubmit}>
                        {!useRecovery ? (
                            <div>
                                <label htmlFor="code" className="block text-sm font-semibold text-gray-800 mb-2">
                                    Kode Autentikator (6 Digit)
                                </label>
                                <input
                                    id="code"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                    placeholder="000000"
                                    required
                                    className="appearance-none block w-full px-4 py-3.5 text-center tracking-[0.5em] text-xl font-mono border-2 border-gray-200 rounded-xl placeholder-gray-300 focus:outline-none focus:ring-4 focus:ring-green-100 focus:border-green-500 transition-all"
                                />
                            </div>
                        ) : (
                            <div>
                                <label htmlFor="recovery_code" className="block text-sm font-semibold text-gray-800 mb-2">
                                    Kode Pemulihan (Recovery Code)
                                </label>
                                <input
                                    id="recovery_code"
                                    type="text"
                                    autoComplete="off"
                                    value={data.recovery_code}
                                    onChange={(e) => setData('recovery_code', e.target.value.toUpperCase())}
                                    placeholder="XXXXX-XXXXX"
                                    required
                                    className="appearance-none block w-full px-4 py-3.5 text-center tracking-widest text-lg font-mono border-2 border-gray-200 rounded-xl placeholder-gray-300 focus:outline-none focus:ring-4 focus:ring-green-100 focus:border-green-500 transition-all"
                                />
                                <p className="mt-2 text-xs text-gray-500">
                                    Sisa kode pemulihan aktif: {remaining_recovery_codes}
                                </p>
                            </div>
                        )}

                        {(errors.code || errors.recovery_code) && (
                            <p className="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl px-4 py-2.5">
                                {errors.code || errors.recovery_code}
                            </p>
                        )}

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full flex justify-center py-3.5 px-4 border border-transparent text-base font-bold rounded-xl text-white bg-gradient-to-r from-green-600 via-green-700 to-green-800 hover:from-green-700 hover:via-green-800 hover:to-green-900 focus:outline-none focus:ring-4 focus:ring-green-200 transition-all shadow-lg disabled:opacity-50"
                        >
                            {processing ? 'Memverifikasi...' : 'Verifikasi & Masuk'}
                        </button>

                        <div className="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2 border-t border-gray-100">
                            <button
                                type="button"
                                onClick={toggleMode}
                                className="text-sm font-semibold text-green-700 hover:text-green-800 underline"
                            >
                                {useRecovery ? 'Gunakan kode autentikator' : 'Gunakan kode pemulihan'}
                            </button>

                            <button
                                type="button"
                                onClick={handleLogout}
                                className="text-sm font-semibold text-gray-600 hover:text-gray-900"
                            >
                                Logout
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}
