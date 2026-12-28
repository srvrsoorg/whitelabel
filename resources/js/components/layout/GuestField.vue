<template>
  <div>
    <label :for="name" :class="['block text-sm font-medium', { required }]">{{ label }}</label>
    <div class="relative mt-1.5">
      <input
        :id="name"
        v-model="value"
        :name="name"
        :type="shown ? 'text' : type"
        :class="['field', { 'pr-10': type === 'password' }]"
        :aria-describedby="hint ? `${name}_hint ${name}_message` : `${name}_message`"
        v-bind="$attrs"
      />
      <PasswordVisibility v-if="type === 'password'" :showPassword="shown" @toggle="shown = !shown" />
    </div>
    <p v-if="hint" :id="`${name}_hint`" class="mt-1.5 text-xs text-muted-fg">{{ hint }}</p>
    <small :id="`${name}_message`" class="error_message text-danger"></small>
  </div>
</template>

<script>
export default {
  name: "GuestField",
  inheritAttrs: false,
  props: {
    modelValue: { type: String, default: "" },
    name: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: "text" },
    hint: { type: String, default: null },
    required: { type: Boolean, default: true },
  },
  emits: ["update:modelValue"],
  data() {
    return { shown: false };
  },
  computed: {
    value: {
      get() {
        return this.modelValue;
      },
      set(value) {
        this.$emit("update:modelValue", value);
      },
    },
  },
};
</script>
