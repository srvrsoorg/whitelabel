<template>
  <div class="relative min-w-0">
    <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-fg" />
    <input
      :value="modelValue"
      type="text"
      :aria-label="$label(placeholder)"
      :placeholder="$label(placeholder)"
      class="field pl-9 pr-9"
      @input="$emit('update:modelValue', $event.target.value); $emit('search')"
    />
    <button
      v-if="modelValue"
      type="button"
      :aria-label="$t('Clear')"
      class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-muted-fg hover:text-foreground"
      @click="$emit('clear')"
    >
      <Icon name="close" />
    </button>
  </div>
</template>

<script>
export default {
  name: "SearchInput",
  props: {
    modelValue: { type: String, default: "" },
    placeholder: { type: String, default: "Search" },
  },
  emits: ["update:modelValue", "search", "clear"],
};
</script>
