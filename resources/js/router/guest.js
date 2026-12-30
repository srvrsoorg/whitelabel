import GuestLayout from "@/pages/layouts/Guest.vue";
export default [
    {
        path: "/register",
        name: "register",
        component: () => import("@/pages/guest/Register.vue"),
        meta: {
            middleware: ["guest"],
            title: "Register",
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/login",
        name: "login",
        component: () => import("@/pages/guest/Login.vue"),
        meta: {
            middleware: ["guest"],
            title: "Log In",
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/two-factor-authentication",
        name: "Tfa",
        component: () => import("@/pages/guest/TfaVerify.vue"),
        meta: {
            middleware: ["guest"],
            title: "Two Factor Authentication",
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/forgot-password",
        name: "forgotPassword",
        component: () => import("@/pages/guest/ForgotPassword.vue"),
        meta: {
            middleware: ["guest"],
            title: "Forgot your password?",
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/reset-password/:token",
        name: "resetPassword",
        component: () => import("@/pages/guest/ResetPassword.vue"),
        meta: {
            middleware: ["guest"],
            title: "Set New Password",
            layout: GuestLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/setup",
        name: "setupPending",
        component: () => import("@/pages/SetupPending.vue"),
        meta: {
            title: "This panel is not ready yet",
            layout: GuestLayout,
            setupReqiures: false,
        },
    },
    {
        path: "/verify-transaction/:key",
        name: "verifyTransaction",
        component: () => import("@/pages/guest/TransactionVerify.vue"),
        meta: {
            title: "Checking your payment",
            setupReqiures: true,
        },
    },
    {
        path: "/:pathMatch(.*)*",
        name: "404",
        component: () => import("@/pages/PageNotFound.vue"),
        meta: {
            layout: GuestLayout,
            title: "Page Not Found",
        },
    },
    {
        path: "/verify/:key",
        name: "userVerification",
        component:()=>import('@/pages/guest/UserVerification.vue'),
        meta: {
            title: "Verifying your email address...",
        },
    },
];
