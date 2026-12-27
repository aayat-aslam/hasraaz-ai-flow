import { useState } from "react";
import { Lock, Mail } from "lucide-react";
import { Link, useNavigate } from "react-router-dom";
import IconInput from "../../components/IconInput";
import AuthLayout from "./AuthLayout";
import { useAuthStore } from "./authStore";
import logo from "../../assets/hasraaz_logo.png";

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
        <AuthLayout>

            <div className="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">

                <div className="text-center mb-8">

                    <img
                        src={logo}
                        alt="Hasraaz AI Flow"
                        className="h-20 w-auto mx-auto"
                    />

                    <h1 className="text-2xl font-bold mt-6">
                        Welcome back
                    </h1>

                    <p className="text-gray-500 mt-2">
                        Sign in to your workspace.
                    </p>

                </div>

                <form onSubmit={handleSubmit} className="space-y-5">

                    {error && (
                        <div className="bg-brand-red-light text-brand-red-dark p-3 rounded-lg text-sm">
                            {error}
                        </div>
                    )}

                    <IconInput
                        type="email"
                        placeholder="Email address"
                        icon={Mail}
                        tone="amber"
                        required
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                    />

                    <IconInput
                        type="password"
                        placeholder="Password"
                        icon={Lock}
                        tone="red"
                        required
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                    />

                    <button
                        disabled={loading}
                        className="w-full bg-brand-blue text-white p-3 rounded-lg font-semibold hover:bg-brand-blue-dark disabled:opacity-50"
                    >
                        {loading ? "Signing in..." : "Sign in"}
                    </button>

                </form>

                <p className="text-center text-sm text-gray-500 mt-6">
                    Don't have an account?{" "}
                    <Link
                        to="/register"
                        className="text-brand-blue font-semibold"
                    >
                        Create account
                    </Link>
                </p>

            </div>
        </AuthLayout>
    );
}
