import { Navigate, Outlet } from "react-router-dom";
import { useAuthStore } from "../features/auth/authStore";

export default function ProtectedRoute() {
    const authenticated = useAuthStore(
        (state) => state.authenticated
    );

    const loading = useAuthStore(
        (state) => state.loading
    );

    const connectionError = useAuthStore(
        (state) => state.connectionError
    );

    const fetchUser = useAuthStore(
        (state) => state.fetchUser
    );

    if (loading) {
        return (
            <div className="min-h-screen flex items-center justify-center">
                Loading...
            </div>
        );
    }

    if (!authenticated && connectionError) {
        return (
            <div className="min-h-screen flex flex-col items-center justify-center gap-4">
                <p>Unable to reach the server.</p>

                <button
                    onClick={() => fetchUser()}
                    className="bg-brand-blue hover:bg-brand-blue-dark text-white px-4 py-2 rounded-lg"
                >
                    Try again
                </button>
            </div>
        );
    }

    if (!authenticated) {
        return <Navigate to="/login" replace />;
    }

    return <Outlet />;
}