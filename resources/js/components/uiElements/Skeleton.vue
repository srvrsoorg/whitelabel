<template>
  <div v-for="n in count" :key="n" role="status" class="my-2 w-full animate-pulse">
    <div :class="['w-full rounded-md bg-muted', height]"></div>
  </div>
</template>

<script>
    export default{
        props: {
            count: {
                type: Number,
                required: true
            },
            height: {
                type: String,
                default: 'h-5'
            },
        }
    }
</script>
