import userLayout from "@/pages/layouts/User.vue";
export default [
    {
        path: "/",
        name: "dashboard",
        component: () => import("@/pages/Overview.vue"),
        meta: {
            middleware: ["auth"],
            title: `Overview`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        path: "/servers",
        name: "customerServers",
        component: () => import("@/pages/Servers.vue"),
        meta: {
            middleware: ["auth"],
            title: `Servers`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
];
