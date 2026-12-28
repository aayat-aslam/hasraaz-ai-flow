import { useAuthStore } from '../../auth/authStore';
import BillingWorkspace from '../BillingWorkspace';

export default function PricingPage() {
    const user = useAuthStore((state) => state.user);

    const organizationId =
        user?.current_organization_id ??
        user?.organizations?.[0]?.id;

    const organization = user?.organizations?.find(
        (item) => item.id === organizationId
    );

    if (
        !organizationId ||
        !organization?.permissions.includes('billing.view')
    ) {
        return <div className="p-6">Billing access denied.</div>;
    }

    return (
        <BillingWorkspace
            key={organizationId}
            organizationId={organizationId}
            canManage={organization.permissions.includes(
                'billing.manage'
            )}
            mode="pricing"
        />
    );
}