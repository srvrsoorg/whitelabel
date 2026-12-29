import toast from "@/plugins/toast-notification";
import { reloadWithLastMessage } from "@/plugins/reload-with-message";
import { t } from "@/language";

const appFile = (page) =>
    page.querySelector('script[type="module"][src*="/build/app"]')?.getAttribute("src").split("/").pop();

// An update of the panel deletes the page files of the old version. A tab that is still
// open then can't load any more pages, so it moves to the new version by a reload.
export function reloadAfterUpdate(router) {
    const loaded = appFile(document);
    let target = null;
    let checking = false;

    router.beforeEach((to) => {
        target = to.fullPath;
    });
    router.afterEach((to) => {
        if (to.fullPath === target) target = null;
    });
    router.onError(() => {
        if (!checking) target = null;
    });

    window.addEventListener("vite:preloadError", async () => {
        if (checking) return;
        checking = true;
        try {
            const answer = await fetch("/", { cache: "no-store" });
            const current = answer.ok && appFile(new DOMParser().parseFromString(await answer.text(), "text/html"));
            if (current && current !== loaded) {
                if (target) window.history.pushState(null, "", target);
                return reloadWithLastMessage();
            }
            toast.error(t("Something went wrong. Please try again."));
        } catch {
            toast.error(t("No connection. Please try again."));
        }
        checking = false;
        target = null;
    });
}
