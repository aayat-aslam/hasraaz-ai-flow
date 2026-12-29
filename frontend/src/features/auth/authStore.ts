import { isAxiosError } from "axios";
import { create } from "zustand";

import { authService } from "../../services/authService";
import type { Theme } from "../theme/theme";

interface User {
    id: number;
    name: string;
    email: string;
    theme: Theme;
    // The name of the file, see avatarUrl.
    avatar?: string | null;
    current_organization_id: string | null;
    organizations: Array<{
        id: string;
        name: string;
        slug: string;
        role: string;
        permissions: string[];
    }>;
}

/** Names the organization for requests that don't do so themselves. */
function rememberOrganization(user: User) {
    const organizationId =
        user.current_organization_id ?? user.organizations[0]?.id;

    if (organizationId) {
        localStorage.setItem("current_organization_id", organizationId);
    }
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

    switchOrganization: (organizationId: string) => Promise<void>;

    /** Also switches to the new one. */
    createOrganization: (name: string) => Promise<void>;

    /** Shows at once, and goes back if it could not be saved. */
    setTheme: (theme: Theme) => Promise<void>;

    /** Null removes the photo. */
    setAvatar: (photo: Blob | null) => Promise<void>;
}

export const useAuthStore = create<AuthState>((set, get) => ({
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

        rememberOrganization(user);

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

            // It may have been switched on another device.
            rememberOrganization(user);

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

    switchOrganization: async (organizationId) => {
        await authService.switchOrganization(organizationId);

        const { user } = get();

        if (!user) return;

        const changed = { ...user, current_organization_id: organizationId };

        rememberOrganization(changed);
        set({ user: changed });
    },

    createOrganization: async (name) => {
        await authService.createOrganization(name);

        try {
            const user = await authService.me();

            rememberOrganization(user);
            set({ user });
        } catch {
            // It exists, so this is no reason to create it again. Asks to
            // load everything again instead.
            set({ user: null, authenticated: false, connectionError: true });
        }
    },

    setTheme: async (theme) => {
        const before = get().user;

        if (!before) return;

        const show = (value: Theme) =>
            set(({ user }) =>
                // Someone else may have logged in meanwhile.
                user?.id === before.id ? { user: { ...user, theme: value } } : {}
            );

        show(theme);

        try {
            await authService.updateTheme(theme);
        } catch (error) {
            show(before.theme);

            throw error;
        }
    },

    setAvatar: async (photo) => {
        const before = get().user;

        if (!before) return;

        let avatar: string | null = null;

        if (photo) {
            avatar = await authService.uploadAvatar(photo);
        } else {
            await authService.deleteAvatar();
        }

        set(({ user }) =>
            // Someone else may have logged in meanwhile.
            user?.id === before.id ? { user: { ...user, avatar } } : {}
        );
    },
}));
