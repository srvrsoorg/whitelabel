<template>
  <TransitionRoot
    :show="openModal"
    as="template"
    enter="duration-200 ease-out"
    enter-from="opacity-0"
    enter-to="opacity-100"
    leave="duration-150 ease-in"
    leave-from="opacity-100"
    leave-to="opacity-0"
  >
    <Dialog as="div" class="relative z-[99999]" @close="$emit('closeModal')">
      <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" />
      <div class="fixed inset-0 z-10 overflow-y-auto">
        <div class="flex min-h-full items-center justify-center p-4">
          <DialogPanel
            :class="[
              'modal relative w-full max-w-md rounded-2xl border border-line bg-popover text-left shadow-float sm:my-8',
              ...customClass,
            ]"
          >
            <DialogTitle
              as="div"
              class="flex items-center gap-3 rounded-t-2xl border-b border-line bg-card-head py-3.5 pl-5 pr-14"
            >
              <span v-if="modelIcon" class="icon-tile"><Icon :name="modelIcon" :size="18" /></span>
              <div class="flex min-w-0 items-center">
                <h2 v-if="modalTitle" class="text-base font-semibold tracking-tight">{{ $label(modalTitle) }}</h2>
                <slot name="titleExtra"></slot>
              </div>
              <slot name="titleDescription"></slot>
            </DialogTitle>
            <button
              type="button"
              :aria-label="$t('Close')"
              class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-md text-muted-fg hover:bg-muted hover:text-foreground"
              @click="$emit('closeModal')"
            >
              <Icon name="close" :size="18" />
            </button>
            <div class="p-5">
              <slot />
            </div>
          </DialogPanel>
        </div>
      </div>
    </Dialog>
  </TransitionRoot>
</template>

<script>
import {
  Dialog,
  DialogPanel,
  DialogTitle,
  TransitionRoot,
} from "@headlessui/vue";
export default {
  props: {
    customClass: {
      type: Array,
      default: [],
    },
    openModal: {
      type: Boolean,
      default: false,
    },
    modalTitle: {
      type: String,
      default: "",
    },
    modelIcon: {
      type: String,
      default: "",
    },
    titleClass: {
      type: Array,
      default: "",
    },
    removeBorder: {
      type: String,
    },
  },
  components: {
    Dialog,
    DialogPanel,
    DialogTitle,
    TransitionRoot,
  },
};
</script>
