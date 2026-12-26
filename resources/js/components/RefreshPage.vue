<script setup>
import { ref } from "vue"
import { watch } from "vue";
import { useRegisterSW } from "virtual:pwa-register/vue";

const { offlineReady, needRefresh, updateServiceWorker } = useRegisterSW();

const dismissedTemporarily = ref(false)

const checkDismissState = () => {
  const dismissUntil = parseInt(sessionStorage.getItem("pwa_dismiss_until") || "0", 10)
  const now = Date.now()

  if (now < dismissUntil) {
    dismissedTemporarily.value = true   
  } else {
    sessionStorage.removeItem("pwa_dismiss_until")
    dismissedTemporarily.value = false 
  }
}

checkDismissState()

watch(needRefresh, (val) => {
  if (val) checkDismissState()
})

const dismissTemporarily = () => {
  const until = Date.now() + 5 * 60 * 1000
  sessionStorage.setItem('pwa_dismiss_until', until.toString())
  dismissedTemporarily.value = true

  setTimeout(() => {
    checkDismissState()
  }, until - Date.now())
}

const reloadPage = async () => {
    offlineReady.value = false;
    needRefresh.value = false;
    updateServiceWorker(true);
    location.reload();
};
</script>

<template>
    <div
        v-if="needRefresh  && !dismissedTemporarily "
        class="panel fixed right-0 bottom-0 pointer-events-auto m-4 p-3 z-[60] text-left w-full sm:max-w-md max-w-[18rem] overflow-hidden"
        role="alert"
    >
        <div class="flex items-start">
            <div class="shrink-0">
                <span class="inline-flex text-foreground"><Icon name="autorenew" :size="18" /></span>
            </div>
            <div class="ml-2.5 flex-1 mt-0.5">
                <div class="mb-1.5">
                    <p class="text-md text-foreground">
                        {{ $t("Update Available") }}
                    </p>
                    <p class="mt-1 text-sm text-muted-fg">
                        {{ $t("A new update is available. Please click the reload button to update.") }}
                    </p>
                </div>
                <div class="mt-2 flex space-x-7">
                    <button
                        @click="reloadPage"
                        class="rounded-md text-sm text-brand-text focus:outline-hidden"
                    >
                        {{ $t("Reload") }}
                    </button>
                </div>
            </div>
            <div class="ml-4 flex shrink-0">
                <button
                    type="button"
                    v-tooltip="
                        $t('Temporarily hides this update notice. It will reappear in 5 minutes.')
                    "
                    @click="dismissTemporarily"
                    class="inline-flex rounded-md text-muted-fg focus:ring-0 focus:ring-offset-0 focus:outline-hidden"
                >
                    <span class="inline-flex"><Icon name="close" :size="18" /></span>
                </button>
            </div>
        </div>
    </div>
</template>

<style>
.pwa-toast {
    position: fixed;
    right: 0;
    bottom: 0;
    margin: 16px;
    padding: 12px;
    border: 1px solid #8885;
    border-radius: 4px;
    z-index: 1;
    text-align: left;
    background-color: white;
}
.pwa-toast .message {
    margin-bottom: 8px;
}
.pwa-toast button {
    border: 1px solid #8885;
    outline: none;
    margin-right: 5px;
    border-radius: 2px;
    padding: 3px 10px;
}
</style>
