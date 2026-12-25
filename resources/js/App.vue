<template>
    <vue-progress-bar :class="progressbarClass"></vue-progress-bar>
	<component :is="currentLayout">
        <RefreshPage></RefreshPage> 
        <router-view></router-view>
    </component>
</template>

<script>
import RefreshPage from '@/components/RefreshPage.vue'
import { getCurrentInstance } from "vue";

export default {
    components:{
        RefreshPage
    },
    data(){
        return{
            ins: getCurrentInstance(),
        }
    },
    computed: {
        // Compute the current layout based on the route's metadata or use 'div' as a default
        currentLayout(){
            return this.$route.meta.layout || 'div'
        },
        progressbarClass() {
            return this.ins.appContext.provides.RADON_LOADING_BAR.options
                .canSuccess
                ? "success-bar"
                : "error-bar";
        },
    }
}
</script>

<style src="vue-multiselect/dist/vue-multiselect.css"></style>
