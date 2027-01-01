import {
  BrowserRouter,
  Routes,
  Route,
  Navigate,
} from "react-router-dom";

import { lazy, Suspense, useEffect, useLayoutEffect } from "react";

import LoginPage from "./features/auth/LoginPage";
import RegisterPage from "./features/auth/RegisterPage";

import DashboardPage from "./pages/DashboardPage";

import WorkflowListPage from "./features/workflows/pages/WorkflowListPage";
import WorkflowCreatePage from "./features/workflows/pages/WorkflowCreatePage";
import WorkflowEditPage from "./features/workflows/pages/WorkflowEditPage";
import WorkflowBuilderPage from "./features/workflows/pages/WorkflowBuilderPage";
import WorkflowVersionsPage from "./features/workflows/pages/WorkflowVersionsPage";

import AppDialog from "./components/AppDialog";
import AppLayout from "./components/AppLayout";
import Loader from "./components/Loader";
import ProtectedRoute from "./components/ProtectedRoute";

import { useAuthStore } from "./features/auth/authStore";
import { applyTheme } from "./features/theme/theme";

import AiProvidersPage from
        "./features/ai/pages/AiProvidersPage";

import AiUsagePage from
        "./features/ai/pages/AiUsagePage";

import TemplatesPage from
        "./features/templates/pages/TemplatesPage";

import AssistantPage from
        "./features/assistant/pages/AssistantPage";

import WorkflowTriggerPage from
        "./features/automation/pages/WorkflowTriggerPage";

import IntegrationMarketplacePage from
        "./features/integrations/pages/IntegrationMarketplacePage";

import OAuthCallbackPage from
        "./features/integrations/pages/OAuthCallbackPage";

import ExecutionMonitorPage from
        "./features/monitoring/pages/ExecutionMonitorPage";

import MonitoringDashboardPage from
        "./features/monitoring/pages/MonitoringDashboardPage";

import InvoicePage from
        "./features/billing/pages/InvoicePage";

import BillingPage from
        "./features/billing/pages/BillingPage";

import PricingPage from
        "./features/billing/pages/PricingPage";

// Loaded when opened, as it is large and most visits don't need it.
const DocsPage = lazy(() => import("./features/docs/pages/DocsPage"));

function AppContent() {
  const fetchUser = useAuthStore(
      (state) => state.fetchUser
  );

  useEffect(() => {
    fetchUser();
  }, [fetchUser]);

  // Another tab switched the organization. This one would go on showing the old
  // one, but save to the new one.
  useEffect(() => {
    const onStorage = ({ key, oldValue, newValue }: StorageEvent) => {
      if (key === "current_organization_id" && oldValue && newValue) {
        window.location.assign("/dashboard");
      }
    };

    window.addEventListener("storage", onStorage);

    return () => window.removeEventListener("storage", onStorage);
  }, []);

  const theme = useAuthStore((state) => state.user?.theme);

  useLayoutEffect(() => {
    if (theme) applyTheme(theme);
  }, [theme]);

  return (
      <Routes>

        <Route path="/login" element={<LoginPage />} />

        <Route path="/register" element={<RegisterPage />} />

        <Route element={<ProtectedRoute />}>
          <Route element={<AppLayout />}>

            <Route
                path="/dashboard"
                element={<DashboardPage />}
            />

            <Route
                path="/workflows"
                element={<WorkflowListPage />}
            />

            <Route
                path="/workflows/create"
                element={<WorkflowCreatePage />}
            />

            <Route
                path="/workflows/:id/edit"
                element={<WorkflowEditPage />}
            />

            <Route
                path="/workflows/:id/versions"
                element={<WorkflowVersionsPage />}
            />

            <Route
                path="/workflows/:id/triggers"
                element={<WorkflowTriggerPage />}
            />

            <Route
                path="/templates"
                element={<TemplatesPage />}
            />

            <Route
                path="/docs/:slug?"
                element={
                  <Suspense fallback={<Loader />}>
                    <DocsPage />
                  </Suspense>
                }
            />

            <Route
                path="/assistant"
                element={<AssistantPage />}
            />

            <Route
                path="/ai/providers"
                element={<AiProvidersPage />}
            />

            <Route
                path="/ai/usage"
                element={<AiUsagePage />}
            />

            <Route
                path="/integrations"
                element={<IntegrationMarketplacePage />}
            />

            <Route
                path="/integrations/oauth/callback/:provider"
                element={<OAuthCallbackPage />}
            />

            <Route
                path="/monitoring"
                element={<MonitoringDashboardPage />}
            />

            <Route
                path="/executions/:id/monitor"
                element={<ExecutionMonitorPage />}
            />

            <Route
                path="/billing"
                element={<BillingPage />}
            />

            <Route
                path="/billing/invoices/:id"
                element={<InvoicePage />}
            />

            <Route
                path="/pricing"
                element={<PricingPage />}
            />

          </Route>

          {/* Full screen, so it has its own toolbar instead of AppLayout. */}
          <Route
              path="/workflows/:id/builder"
              element={<WorkflowBuilderPage />}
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
        <AppDialog />
      </BrowserRouter>
  );
}