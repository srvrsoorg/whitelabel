import axios from "axios";
import { useAuthStore } from "@/store/auth";
import Router from '@/router'
import { rememberLoginMessage } from "@/plugins/login-message";
import { language, t } from "@/language";

const instance = axios.create({
    baseURL: `${window.location.protocol}//${window.location.host}/api`,
});

instance.interceptors.request.use(
    (config) => {
        let token = useAuthStore().access_token;
        if (token) {
            config.headers["Authorization"] = `Bearer ${token}`;
        }
        config.headers["X-Language"] = language.value;
        return config;
    },
    (error) => {
        return Promise.reject(error);
    }
);

instance.interceptors.response.use(
    (response) => response,
    (error) => {
        // The pages read error.response, which is missing without a connection.
        error.response ??= {
            status: 0,
            data: { message: t("No connection. Please try again.") },
        };
        if (error.response.status === 401) {
            // The API's own word for it in English; its other messages with a 401 stay.
            if (error.response.data?.message === "Unauthenticated.") {
                error.response.data.message = t("Please log in to continue.");
            }
            rememberLoginMessage(error.response.data?.message);
            useAuthStore().authLogout();
            Router.push({ name: "login" });
        } else if (error.response.status === 403 && useAuthStore().authenticated) {
            error.response.data = {
                message: t("You are not authorized to access this page!"),
                ...error.response.data,
            };
            Router.push({ name: "dashboard" });
        }
        throw error;
    }
);

export default instance;
