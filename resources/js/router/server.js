import userLayout from "@/pages/layouts/User.vue";
export default [
    {
        name: "serverConnect",
        path: "/server/connect",
        component: () => import("@/pages/ConnectServer.vue"),
        meta: {
            middleware: ["auth"],
            title: `Connect | Server`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        name: "customerServer",
        path: "/server/:server(\\d+)",
        component: () => import("@/pages/ServerDetails.vue"),
        meta: {
            middleware: ["auth"],
            title: `Details | Server`,
            layout: userLayout,
            setupReqiures: true,
        },
    },
    {
        path: '/server/:server/status',
        name: "InstallationStatus",
        component: () => import("@/pages/InstallationStatus.vue"),
        meta: {
                  middleware: ["auth"],
                  title: `Installation Status | Server`,
                  layout: userLayout,
                  setupReqiures: true,
                },
      },
    
];
