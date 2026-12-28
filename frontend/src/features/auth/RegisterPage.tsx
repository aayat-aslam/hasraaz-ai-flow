import { useState } from "react";
import { Building2, Lock, Mail, User } from "lucide-react";
import { Link, useNavigate } from "react-router-dom";
import IconInput from "../../components/IconInput";
import AuthLayout from "./AuthLayout";
import { useAuthStore } from "./authStore";
import { PRIMARY_BUTTON } from "../../utils/depth";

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
        <AuthLayout
            title="Create your account"
            subtitle="Start automating your business workflows."
        >
            <form onSubmit={handleSubmit} className="space-y-4">

                {error && (
                    <div
                        role="alert"
                        className="bg-brand-red-light text-brand-red-dark p-3 rounded-lg text-sm"
                    >
                        {error}
                    </div>
                )}

                <IconInput
                    icon={User}
                    tone="blue"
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

                <IconInput
                    icon={Mail}
                    tone="amber"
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

                <IconInput
                    icon={Building2}
                    tone="green"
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

                <IconInput
                    icon={Lock}
                    tone="red"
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

                <IconInput
                    icon={Lock}
                    tone="red"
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
                    className={`w-full bg-brand-blue text-white p-3 rounded-lg font-semibold hover:bg-brand-blue-dark disabled:opacity-50 ${PRIMARY_BUTTON}`}
                >
                    {loading ? "Creating account..." : "Create account"}
                </button>

            </form>

            <p className="text-center text-sm text-gray-700 mt-6">
                Already have an account?{" "}
                <Link
                    to="/login"
                    className="text-brand-blue font-semibold"
                >
                    Sign in
                </Link>
            </p>
        </AuthLayout>
    );
}
