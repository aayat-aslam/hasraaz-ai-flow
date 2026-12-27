import { useAuthStore } from "../features/auth/authStore";

export default function DashboardPage() {
    const user = useAuthStore(
        (state) => state.user
    );

    const logout = useAuthStore(
        (state) => state.logout
    );

    const organization = user?.organizations.find(
        (item) =>
            item.id === user.current_organization_id
    );

    return (
        <div className="min-h-screen bg-slate-100">

            <header className="bg-white border-b p-5 flex justify-between">

                <h1 className="text-xl font-bold text-indigo-600">
                    Hasraaz AI Flow
                </h1>

                <button
                    onClick={logout}
                    className="bg-red-500 text-white px-4 py-2 rounded-lg"
                >
                    Logout
                </button>

            </header>

            <main className="max-w-6xl mx-auto p-8">

                <h2 className="text-3xl font-bold">
                    Welcome, {user?.name}
                </h2>

                <p className="text-gray-500 mt-2">
                    Your AI automation workspace is ready.
                </p>

                <div className="bg-white rounded-xl shadow-sm p-6 mt-8">

                    <h3 className="font-semibold text-lg">
                        Organization
                    </h3>

                    <p className="mt-3 text-gray-600">
                        {organization?.name ?? "No organization selected"}
                    </p>

                    <p className="text-sm text-gray-400 mt-1">
                        {organization?.role ?? ""}
                    </p>

                </div>

            </main>
        </div>
    );
}