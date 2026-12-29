import { useAuthStore } from "../../auth/authStore";

/** What the user may do in the current organization. The backend decides. */
export function useBillingAccess() {
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ?? user?.organizations?.[0]?.id;

    const permissions =
        user?.organizations?.find((item) => item.id === organizationId)
            ?.permissions ?? [];

    if (!organizationId || !permissions.includes("billing.view")) {
        return null;
    }

    return {
        organizationId,
        canManage: permissions.includes("billing.manage"),
    };
}
