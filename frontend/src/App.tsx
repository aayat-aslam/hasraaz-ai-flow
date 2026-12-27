import {
  BrowserRouter,
  Routes,
  Route,
  Navigate,
} from "react-router-dom";

import { useEffect } from "react";

import LoginPage from "./features/auth/LoginPage";
import RegisterPage from "./features/auth/RegisterPage";

import DashboardPage from "./pages/DashboardPage";

import ProtectedRoute from "./components/ProtectedRoute";

import { useAuthStore } from "./features/auth/authStore";

function AppContent() {
  const fetchUser = useAuthStore(
      (state) => state.fetchUser
  );

  useEffect(() => {
    fetchUser();
  }, [fetchUser]);

  return (
      <Routes>

        <Route path="/login" element={<LoginPage />} />

        <Route path="/register" element={<RegisterPage />} />

        <Route element={<ProtectedRoute />}>

          <Route
              path="/dashboard"
              element={<DashboardPage />}
          />

        </Route>

        <Route
            path="/"
            element={<Navigate to="/dashboard" replace />}
        />

        <Route
            path="*"
            element={<Navigate to="/" replace />}
        />

      </Routes>
  );
}

export default function App() {
  return (
      <BrowserRouter>
        <AppContent />
      </BrowserRouter>
  );
}