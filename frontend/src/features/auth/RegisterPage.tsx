import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useAuthStore } from "./authStore";

export default function RegisterPage() {
    const navigate = useNavigate();

    const register = useAuthStore(
        (state) => state.register
    );

    const [form, setForm] = useState({
        name: "",
        email: "",
        organization_name: "",
        password: "",
        password_confirmation: "",
    });

    const [error, setError] = useState("");
    const [loading, setLoading] = useState(false);

    const handleSubmit = async (
        event: React.FormEvent
    ) => {
        event.preventDefault();

        setError("");
        setLoading(true);

        try {
            await register(form);

            navigate("/dashboard");

        } catch (err: any) {
            const errors = err.response?.data?.errors;

            setError(
                errors
                    ? Object.values(errors).flat().join(" ")
                    : err.response?.data?.message ??
                    "Registration failed."
            );

        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="min-h-screen bg-slate-950 flex items-center justify-center p-6">

            <div className="w-full max-w-md bg-white rounded-2xl shadow-2xl p-8">

                <div className="text-center mb-8">

                    <div className="text-3xl font-bold text-indigo-600">
                        Hasraaz AI Flow
                    </div>

                    <h1 className="text-2xl font-bold mt-6">
                        Create your account
                    </h1>

                    <p className="text-gray-500 mt-2">
                        Start automating your business workflows.
                    </p>

                </div>

                <form onSubmit={handleSubmit} className="space-y-4">

                    {error && (
                        <div className="bg-red-50 text-red-600 p-3 rounded-lg text-sm">
                            {error}
                        </div>
                    )}

                    <input
                        className="w-full border rounded-lg p-3"
                        placeholder="Full name"
                        required
                        value={form.name}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                name: e.target.value,
                            })
                        }
                    />

                    <input
                        className="w-full border rounded-lg p-3"
                        type="email"
                        placeholder="Email address"
                        required
                        value={form.email}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                email: e.target.value,
                            })
                        }
                    />

                    <input
                        className="w-full border rounded-lg p-3"
                        placeholder="Organization name"
                        required
                        value={form.organization_name}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                organization_name: e.target.value,
                            })
                        }
                    />

                    <input
                        className="w-full border rounded-lg p-3"
                        type="password"
                        placeholder="Password (minimum 12 characters)"
                        minLength={12}
                        required
                        value={form.password}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                password: e.target.value,
                            })
                        }
                    />

                    <input
                        className="w-full border rounded-lg p-3"
                        type="password"
                        placeholder="Confirm password"
                        required
                        value={form.password_confirmation}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                password_confirmation: e.target.value,
                            })
                        }
                    />

                    <button
                        disabled={loading}
                        className="w-full bg-indigo-600 text-white p-3 rounded-lg font-semibold hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {loading ? "Creating account..." : "Create account"}
                    </button>

                </form>

                <p className="text-center text-sm text-gray-500 mt-6">
                    Already have an account?{" "}
                    <Link
                        to="/login"
                        className="text-indigo-600 font-semibold"
                    >
                        Sign in
                    </Link>
                </p>

            </div>
        </div>
    );
}
