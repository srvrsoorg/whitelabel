<template>
  <TransitionRoot
    as="template"
    :show="open"
    enter="ease-out duration-200"
    enter-from="opacity-0"
    enter-to="opacity-100"
    leave="ease-in duration-150"
    leave-from="opacity-100"
    leave-to="opacity-0"
  >
    <Dialog as="div" class="relative z-[9999999]" @close="closeModal">
      <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" />
      <div class="fixed inset-0 z-10 overflow-y-auto">
        <div class="flex min-h-full items-center justify-center p-4">
          <DialogPanel
            :class="[
              'relative w-full max-w-lg rounded-2xl border border-line bg-popover text-left shadow-float',
              ...customClass,
            ]"
          >
            <DialogTitle
              as="h2"
              class="flex items-center gap-3 rounded-t-2xl border-b border-line bg-card-head py-3.5 pl-5 pr-14 text-base font-semibold tracking-tight"
            >
              <span :class="['flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl', tileClass]">
                <slot name="icon"></slot>
              </span>
              {{ $label(confirmationTitle) }}
            </DialogTitle>
            <button
              type="button"
              :aria-label="$t('Close')"
              class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-md text-muted-fg hover:bg-muted hover:text-foreground"
              @click="closeModal"
            >
              <Icon name="close" :size="18" />
            </button>
            <div class="px-5 py-4">
              <slot name="content"></slot>
            </div>
            <div class="flex flex-wrap justify-end gap-2 rounded-b-2xl border-t border-line bg-card-head px-5 py-3.5">
              <button type="button" class="btn btn-neutral" @click="closeModal" ref="cancelButtonRef">
                {{ $label(cancelBtnTitle) }}
              </button>
              <button
                type="button"
                :disabled="isDisabled"
                :class="['btn', isDanger ? 'btn-danger' : 'btn-brand']"
                @click="submit"
              >
                <Icon v-if="showBtnLoader" name="spinner" class="animate-spin" />
                {{ showBtnLoader ? $t("Processing") : submitBtnTitle }}
                <span v-if="timer > 0">({{ timer }})</span>
              </button>
            </div>
          </DialogPanel>
        </div>
      </div>
    </Dialog>
  </TransitionRoot>
</template>

<script>
import { useAuthStore } from '@/store/auth';
import {
  Dialog,
  DialogPanel,
  DialogTitle,
  TransitionRoot,
} from "@headlessui/vue";
export default {
  components: {
    Dialog,
    DialogPanel,
    DialogTitle,
    TransitionRoot,
  },
  props: {
    customClass: {
      type: Array,
      default: [],
    },
    showLoader: {
      type: Boolean,
      default: false,
    },
    submitBtnTitle: {
      type: String,
      required: true,
    },
    cancelBtnTitle: {
        type: String,
        required: false,
        default: 'Cancel'
      },
    confirmationTitle: {
      type: String,
      required: true,
    },
    show: {
      type: Boolean,
      default: false,
    },
    btnBgColor: {
      type: String,
    },
    disableButton: {
      type: Boolean,
      default: false,
      required: false,
    },
     timerValue: {
       type: Number,
       required: false
      }
  },
  computed: {
    // Pages name the colour of a harmless question; without one it's about losing something.
    isDanger() {
      return !this.btnBgColor || this.btnBgColor.includes("danger") || this.btnBgColor.includes("red");
    },
    tileClass() {
      if (this.isDanger) return "bg-danger/10 text-danger";
      return this.btnBgColor.includes("success") ? "bg-success/10 text-success" : "bg-warning/10 text-warning";
    },
    isDisabled() {
        if (this.timer > 0) {
            return true; // ⏳ 5 second wait
        }
        return this.timer > 0 || this.showBtnLoader || this.disableButton;
    },
    authStore(){
        return useAuthStore()
    },
    user(){
        return this.authStore.user
    },
  },
  watch: {
    show(val) {
      this.init(val);
    },
    timer(val) {
      if (val === 0) {
        this.resetTimer();
      }
    },
    showLoader(val) {
      this.showBtnLoader = val;
    },
    'user': {
        handler(val){
            if(this.timerValue){
                this.timer = this.timerValue
            }else{
                this.timer = val && (val.confirmation_timer || val.confirmation_timer == 0) ? val.confirmation_timer : 5
            }
        }
    }
  },
  data() {
    return {
      timer: 5,
      open: false,
      showBtnLoader: false,
      interval: null,
    };
  },
  methods: {
    init(val) {
      this.open = val;
        if(val){
            if(this.timerValue){
                this.timer = this.timerValue
            }else{
                this.timer = this.user && (this.user.confirmation_timer || this.user.confirmation_timer == 0) ? this.user.confirmation_timer : 5
            }
            this.interval = setInterval(()=>{
                this.timer = this.timer - 1
            }, 1000)
        }
    },
    resetTimer() {
      this.timer = 0;
      clearInterval(this.interval);
    },
    closeModal() {
      this.showBtnLoader = false;
      this.open = false;
      this.resetTimer();
      this.$emit("closeModal", false);
    },
    submit() {
      this.$emit("confirm");
    },
  },
};
</script>
