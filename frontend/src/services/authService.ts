import type { Theme } from "../features/theme/theme";
import { api } from "./api";

export interface RegisterPayload {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    organization_name: string;
}

export interface LoginPayload {
    email: string;
    password: string;
}

export const authService = {
    async register(payload: RegisterPayload) {
        const response = await api.post(
            "/auth/register",
            payload
        );

        return response.data;
    },

    async login(payload: LoginPayload) {
        const response = await api.post(
            "/auth/login",
            payload
        );

        return response.data.data;
    },

    async me() {
        const response = await api.get("/auth/me");

        return response.data.data;
    },

    async updateTheme(theme: Theme) {
        await api.patch("/auth/me", { theme });
    },

    /** Answers with the name of the saved file. */
    async uploadAvatar(photo: Blob): Promise<string> {
        const form = new FormData();
        form.append("avatar", photo, "avatar.jpg");

        const response = await api.post("/auth/me/avatar", form, {
            headers: { "Content-Type": "multipart/form-data" },
        });

        return response.data.data.avatar;
    },

    async deleteAvatar() {
        await api.delete("/auth/me/avatar");
    },

    async logout() {
        return api.post("/auth/logout");
    },

    async refresh() {
        return api.post("/auth/refresh");
    },

    async createOrganization(name: string) {
        await api.post("/organizations", { name });
    },

    async switchOrganization(organizationId: string) {
        return api.post("/organizations/switch", {
            organization_id: organizationId,
        });
    },
};