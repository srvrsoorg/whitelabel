<template>
  <button
    type="button"
    :aria-label="showPassword ? $t('Hide password') : $t('Show password')"
    class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-lg text-muted-fg hover:text-foreground"
    @click="$emit('toggle')"
  >
    <Icon :name="showPassword ? 'visibility_off' : 'visibility'" />
  </button>
</template>

<script>
export default {
  props: {
    showPassword: {
      type: Boolean,
      default: false,
    },
  },
  emits: ["toggle"],
};
</script>
