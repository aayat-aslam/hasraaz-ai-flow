import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useAuthStore } from "./authStore";

export default function LoginPage() {
    const navigate = useNavigate();

    const login = useAuthStore(
        (state) => state.login
    );

    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");

    const [error, setError] = useState("");
    const [loading, setLoading] = useState(false);

    const handleSubmit = async (
        event: React.FormEvent
    ) => {
        event.preventDefault();

        setError("");
        setLoading(true);

        try {
            await login(email, password);

            navigate("/dashboard");

        } catch (err: any) {
            setError(
                err.response?.data?.message ??
                "Unable to sign in."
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
                        Welcome back
                    </h1>

                    <p className="text-gray-500 mt-2">
                        Sign in to your workspace.
                    </p>

                </div>

                <form onSubmit={handleSubmit} className="space-y-5">

                    {error && (
                        <div className="bg-red-50 text-red-600 p-3 rounded-lg text-sm">
                            {error}
                        </div>
                    )}

                    <input
                        type="email"
                        placeholder="Email address"
                        className="w-full border rounded-lg p-3"
                        required
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                    />

                    <input
                        type="password"
                        placeholder="Password"
                        className="w-full border rounded-lg p-3"
                        required
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                    />

                    <button
                        disabled={loading}
                        className="w-full bg-indigo-600 text-white p-3 rounded-lg font-semibold hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {loading ? "Signing in..." : "Sign in"}
                    </button>

                </form>

                <p className="text-center text-sm text-gray-500 mt-6">
                    Don't have an account?{" "}
                    <Link
                        to="/register"
                        className="text-indigo-600 font-semibold"
                    >
                        Create account
                    </Link>
                </p>

            </div>
        </div>
    );
}
