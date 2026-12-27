import { isAxiosError } from "axios";
import { create } from "zustand";

import { authService } from "../../services/authService";

interface User {
    id: number;
    name: string;
    email: string;
    current_organization_id: string | null;
    organizations: Array<{
        id: string;
        name: string;
        slug: string;
        role: string;
        permissions: string[];
    }>;
}

interface AuthState {
    user: User | null;
    loading: boolean;
    authenticated: boolean;
    connectionError: boolean;

    login: (email: string, password: string) => Promise<void>;

    register: (payload: {
        name: string;
        email: string;
        password: string;
        password_confirmation: string;
        organization_name: string;
    }) => Promise<void>;

    fetchUser: () => Promise<void>;

    logout: () => Promise<void>;
}

export const useAuthStore = create<AuthState>((set) => ({
    user: null,
    loading: true,
    authenticated: false,
    connectionError: false,

    login: async (email, password) => {
        const response = await authService.login({
            email,
            password,
        });

        localStorage.setItem(
            "access_token",
            response.access_token
        );

        const user = await authService.me();

        const organizationId =
            user.current_organization_id ??
            user.organizations[0]?.id;

        if (organizationId) {
            localStorage.setItem(
                "current_organization_id",
                organizationId
            );
        }

        set({
            user,
            authenticated: true,
            loading: false,
        });
    },

    register: async (payload) => {
        const response = await authService.register(payload);

        localStorage.setItem(
            "access_token",
            response.access_token
        );

        localStorage.setItem(
            "current_organization_id",
            response.organization.id
        );

        const user = await authService.me();

        set({
            user,
            authenticated: true,
            loading: false,
        });
    },

    fetchUser: async () => {
        set({ loading: true, connectionError: false });

        const token = localStorage.getItem("access_token");

        if (!token) {
            set({
                user: null,
                authenticated: false,
                loading: false,
            });

            return;
        }

        try {
            const user = await authService.me();

            set({
                user,
                authenticated: true,
                loading: false,
            });
        } catch (error) {
            const unauthorized =
                isAxiosError(error) && error.response?.status === 401;

            // Only a rejected token ends the session.
            if (unauthorized) {
                localStorage.removeItem("access_token");
                localStorage.removeItem("current_organization_id");
            }

            set({
                connectionError: !unauthorized,
                user: null,
                authenticated: false,
                loading: false,
            });
        }
    },

    logout: async () => {
        try {
            await authService.logout();
        } finally {
            localStorage.removeItem("access_token");
            localStorage.removeItem("current_organization_id");

            set({
                user: null,
                authenticated: false,
                loading: false,
            });
        }
    },
}));
