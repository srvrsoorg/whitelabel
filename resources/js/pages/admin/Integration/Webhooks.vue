<template>
    <Breadcrumb :breadcrumb="breadcrumb" />
    <div class="sm:flex justify-between items-center gap-5">
        <div class="flex items-center gap-1">
            <h1 class="text-2xl font-semibold tracking-tight text-foreground flex items-center">
                {{ $t("Webhooks") }}
            </h1>
            <span v-tooltip="$t('Set up a webhook URL to receive instant notifications for key events like user actions, transactions, and ticket updates — delivered as structured JSON payloads to your system.')" class="inline-flex text-brand-text cursor-pointer"><Icon name="info" :size="18" /></span>
        </div>
        <div class="flex flex-wrap justify-end gap-5 items-center mt-3 sm:mt-0">
            <Button @click="openCreateWebhookModal"> {{ $t("Create") }} </Button>
            <div class="flex items-center gap-5 sm:mt-0">
                <RefreshButton :loading="refreshing" @click="fetchWebhooks(pagination.current_page)" />
            </div>
        </div>
    </div>
    <div class="h-full mt-5">
        <Table :head="thead" v-if="webhooks.length > 0" :busy="refreshing">
            <tr
                class="hover:bg-muted/50"
                v-for="webhook in webhooks"
                :key="webhook.id"
            >
                <td class="py-3 px-4 font-medium">#{{ webhook.id }}</td>
                <td class="whitespace-nowrap py-3 px-4 max-w-44 truncate" >
                    <span v-tooltip="webhook.name">{{ webhook.name }}</span>
                </td>
                <td class="whitespace-nowrap py-3 px-4 max-w-60 truncate" >
                    <span v-tooltip="webhook.url">{{ webhook.url }}</span>
                </td>
                <td class="whitespace-nowrap py-3 px-4">
                    <div class="flex gap-2 items-center">
                        <template v-if="webhook.events.length > 0">
                            <template v-for="(event,key) in webhook.events.slice(0, 2)" :key="key">
                                <Badge :badgeTitle="event.name" variant="dark" :rounded="true"/>
                            </template>
                            <button
                                v-if="webhook.events.length > 2"
                                @click="openShowEventsModal(webhook)"
                                class="bg-muted text-muted-fg rounded-full px-2.5 py-1 ring-1 ring-line text-xs"
                            >
                                {{ $t("+{count} more", { count: webhook.events.length - 2 }) }}
                            </button>
                        </template>
                        <template v-else>
                            <span>-</span>
                        </template>
                    </div>
                </td>
                <td class="whitespace-nowrap py-3 px-3 max-w-60">
                    <div class="grid gap-1.5">
                        <Badge v-if="webhook.last_event" :badgeTitle="webhook.last_event" variant="dark" :rounded="true" class="w-fit"/>
                        <span class="pl-1.5">{{ formatDate(webhook?.last_hit) }}</span>
                    </div>
                </td>
                <td class="whitespace-nowrap py-3 px-4 text-center">
                    <Switch
                        @update:modelValue="toggleWebhook(webhook.id, $event)"
                        v-model="webhook.status"
                        :class="[
                            webhook.status
                                ? 'bg-brand'
                                : 'bg-field',
                            'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
                        ]"
                    >
                        <span class="sr-only">{{ $t("Active") }}</span>
                        <span
                        aria-hidden="true"
                        :class="[
                            webhook.status ? 'translate-x-5' : 'translate-x-0',
                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                        ]"
                        />
                    </Switch>
                </td>
                <td class="whitespace-nowrap py-3 px-4 text-center">
                    <div class="flex items-center gap-2 justify-center">
                        <router-link :to="{
                            name: 'WebhookHistory',
                            params: {
                                id: webhook.id
                            }
                         }" v-tooltip="$t('Webhook History')" class="btn-row w-8"><Icon name="history" /></router-link>
                        <button
                            v-tooltip="webhook.status === 1 ? $t('Send Test') : $t('Enable webhook to trigger.')"
                            @click="sendTest(webhook.id)"
                            :disabled="webhook.status !== 1"
                            :class="[
                              'rounded-md p-1.5 text-[20px] ',
                                webhook.status === 1
                                ? 'bg-brand/10 text-brand-text cursor-pointer'
                                : 'bg-brand/10 text-brand-text opacity-50 cursor-not-allowed'
                            ]"
                          ><Icon name="arrow_outward" /></button>
                        <button v-tooltip="$t('Update')" @click="openUpdateWebhookModal(webhook)" class="btn-row w-8"><Icon name="edit_square" /></button>
                         <button v-tooltip="$t('Delete')" @click="openWebhookDeleteConfirmation(webhook)" class="btn-row w-8 btn-row-danger"><Icon name="delete" /></button>
                    </div>
                </td>
            </tr>
            <template #pagination>
        <Pagination
          v-model:perPage="per_page"
          :pagination="pagination"
          :busy="refreshing"
          @page-change="handlePageChange"
          @per-page-change="handlePerPageChange"
        />
      </template>
        </Table>
        <template v-else>
            <TableSkeleton :head="thead" v-if="refreshing" />
            <Table :head="thead" v-else>
                <tr>
                    <td colspan="7" class="px-6 py-8 text-center text-muted-fg">
                        {{ refreshing ? $t("Please wait...") : $t("No Webhooks Found") }}
                    </td>
                </tr>
            </Table>
        </template>
    </div>

    <Confirmation
        :show="showWebhookDeleteConfirmation"
        @closeModal="closeWebhookDeleteConfirmation"
        :showLoader="showLoader"
        :confirmationTitle="$t('Delete Webhook')"
        :submitBtnTitle="$t('Yes, I\'m sure')"
        @confirm="deleteWebhook"
    >
        <template #icon>
            <span class="inline-flex text-danger"><Icon name="delete" :size="18" /></span>
        </template>
        <template #content>
            <p class="my-5 text-sm font-medium" v-if="this.currentWebhook"> 
                {{ $t("Are you sure you want to delete this webhook ({name})?", { name: currentWebhook.name }) }}
            </p>
        </template>
    </Confirmation>

    <Modal
        :show="showEventsModal"
        @closeModal="closeShowEventsModal"
        :modalTitle="$t('Events')"
        :modelIcon="'bolt'"
    >
        <div class="flex flex-wrap gap-x-2 gap-y-3 mt-1" v-if="currentWebhook">
            <template v-for="(event,key) in currentWebhook.events" :key="key">
                <Badge :badgeTitle="event.name" variant="dark" :rounded="true"/>
            </template>
        </div>
    </Modal>

    <Modal
        :show="showCreateOrUpdateWebhookModal"
        @closeModal="closeCreateOrUpdateWebhookModal"
        :modalTitle="isUpdate ? $t('Update Webhook') : $t('Create Webhook')"
        :modelIcon="'webhook'"
        :customClass="['overflow-visible md:max-w-2xl']"
    >
        <div class="">
            <div class="">
                <label
                    for="name"
                    class="text-sm required font-medium"
                >
                    {{ $t("Name") }}
                </label>
                <input
                    v-model="webhook.name"
                    type="text"
                    name="name"
                    id="name"
                    class="field mt-1"
                    :placeholder="$t('e.g. Billing Update Hook')"
                />
                <small
                    id="name_message"
                    class="error_message text-danger text-xs"
                ></small>
            </div>
            <div class="mt-2.5">
                <label
                    for="name"
                    class="text-sm required font-medium"
                >
                    {{ $t("URL") }}
                </label>
                <input
                    v-model="webhook.url"
                    type="text"
                    name="url"
                    id="url"
                    class="field mt-1"
                    :placeholder="$t('Enter URL')"
                />
                <small
                    id="url_message"
                    class="error_message text-danger text-xs"
                ></small>
            </div>
            <div class="mt-2.5">
                <label
                    for="name"
                    class="text-sm font-medium"
                >
                    {{ $t("Secret") }}
                </label>
                <input
                    v-model="webhook.secret"
                    type="text"
                    name="secret"
                    id="secret"
                    class="field mt-1"
                    :placeholder="$t('Enter Secret')"
                />
                <small
                    id="Secret_message"
                    class="error_message text-danger text-xs"
                ></small>
                <div v-if="isUpdate && webhook.secret" class="mt-3 bg-brand/10 text-brand-text text-sm px-4 py-2 rounded-md">
                    <b class="font-medium"> {{ $t("Note:") }}</b> {{ $t("There is currently a secret configured for this webhook. If you've lost or forgotten this secret, you can change it, but be aware that any integrations using this secret will need to be updated.") }}</div>
                </div>
            <div class="mt-2.5">
                <label
                    for="events"
                    class="text-sm required font-medium"
                >
                    {{ $t("Events") }}
                </label>
                <multiselect
                  :selectLabel="$t('Press enter to select')"
                  :selectedLabel="$t('Selected')"
                  :deselectLabel="$t('Press enter to remove')"
                    v-model="selectedEvents"
                    :options="events"
                    :multiple="true"
                    :close-on-select="false"
                    :clear-on-select="false"
                    :searchable="true"
                    :hideSelected="false"
                    :placeholder="$t('Select events')"
                    label="name"
                    track-by="id"
                    class="mt-1"
                    :value="event => event.id"
                    ref="multiselect"
                >
                    <template #caret="{ toggle }">
                        <div class="multiselect__select"  @mousedown.prevent.stop="toggle">
                            <span class="inline-flex mt-0.5"><Icon name="keyboard_arrow_down" :size="18" /></span>
                        </div>
                    </template>
                  <template #noResult>{{ $t("Nothing found. Please try another search.") }}</template>
                </multiselect>
                <small
                    class="text-danger error_message text-xs"
                    id="event_ids_message"
                ></small>
            </div>
            <div class="mt-2.5">
                <label
                    for="status"
                    class="text-sm required font-medium"
                >
                    {{ $t("Status") }}
                </label>
                <select
                    id="status"
                    v-model="webhook.status"
                    :placeholder="$t('Select a Status')"
                    class="field border-sm mt-1"
                >
                    <option :value="true">{{ $t("Enable") }}</option>
                    <option :value="false">{{ $t("Disable") }}</option>
                </select>
                <small
                    id="status_message"
                    class="error_message text-danger text-xs"
                ></small>
            </div>
        </div>
        <div class="flex flex-wrap justify-end gap-2 pt-5">
            <button @click="closeCreateOrUpdateWebhookModal" type="button" class="btn btn-neutral">
                {{ $t("Cancel") }}
            </button>
            <Button :disabled="savingWebhook" @click="createOrUpdateWebhook">
                <Icon v-if="savingWebhook" name="spinner" class="animate-spin" />
                {{ savingWebhook ? $t("Please wait...") : isUpdate ? $t("Update") : $t("Create") }}
            </Button>
        </div>
    </Modal>
</template>

<script>
import { Switch } from "@headlessui/vue";
import Multiselect from "vue-multiselect";

export default {
    name: "Webhooks",
    components: { Switch, Multiselect },
    data() {
        return {
            breadcrumb: {
                icon: "rule_settings",
                pages: [
                    { name: "Integrations" },
                    { name: "Webhooks" }
                ]
            },
            refreshing: false,
            thead: ['ID', 'Name', 'URL', 'Events','Last Sent', {title: 'Status', classes: 'text-center'}, {title: 'Actions', classes: 'text-center'}],
            webhooks: [],
            pagination: null,
            per_page: 10,
            showEventsModal: false,
            currentWebhook: null,
            fetchingEvents: false,
            showCreateOrUpdateWebhookModal: false,
            events: [],
            webhook: {
                name: '',
                url: '',
                secret: '',
                event_ids: [],
                status: true
            },
            savingWebhook: false,
            showWebhookDeleteConfirmation: false,
            showLoader: false,
            isUpdate: false
        }
    },
    mounted(){
        this.fetchWebhooks()
        this.fetchEvents()
    },
    computed: {
        selectedEvents: {
            get() {
                return this.events.filter(event => this.webhook.event_ids.includes(event.id));
            },
            set(selected) {
                this.webhook.event_ids = selected.map(event => event.id);
            }
        }
    },
    methods: {
        openCreateWebhookModal(){
            this.showCreateOrUpdateWebhookModal = true
        },
        closeCreateOrUpdateWebhookModal(){
            this.showCreateOrUpdateWebhookModal = false
            this.isUpdate = false
            this.resetFormData()
        },
        openUpdateWebhookModal(webhook){
            this.setWebhookData(webhook)
            this.showCreateOrUpdateWebhookModal = true
            this.isUpdate = true
        },
        openShowEventsModal(webhook){
            this.currentWebhook = webhook
            this.showEventsModal = true
        },
        closeShowEventsModal(){
            this.showEventsModal = false
            this.currentWebhook = null
        },
        openWebhookDeleteConfirmation(webhook){
            this.currentWebhook = webhook
            this.showWebhookDeleteConfirmation = true
        },
        closeWebhookDeleteConfirmation(){
            this.showWebhookDeleteConfirmation = false
            this.showLoader = false
            this.currentWebhook = null
        },
        handlePageChange(newPage) {
            this.fetchWebhooks(newPage);
        },
        handlePerPageChange() {
            this.fetchWebhooks(1);
        },
        setWebhookData(webhook){
            this.webhook.id = webhook.id
            this.webhook.name = webhook.name
            this.webhook.secret = webhook.secret
            this.webhook.url = webhook.url
            this.webhook.status = webhook.status ? true : false
            this.webhook.event_ids = webhook.events ? webhook.events.map(event => event.id) : []
        },
        resetFormData(){
            this.webhook.name = ''
            this.webhook.url = ''
            this.webhook.secret = ''
            this.webhook.event_ids = ''
            this.webhook.status = true
            delete this.webhook.id
        },
        async fetchWebhooks(page = 1){
            this.refreshing = true
            await this.$axios.get(`/admin/webhooks?per_page=${this.per_page}&page=${page}`).then(({data}) => {
                this.webhooks = data.webhooks.data
                this.pagination = data.webhooks
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            }).finally(() => {
                this.refreshing = false;
            });
        },
        async fetchEvents(){
            await this.$axios.get(`/admin/webhooks/events`).then(({data}) => {
                this.events = data.events
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            })
        },
        async toggleWebhook(id){
            await this.$axios.patch(`/admin/webhooks/${id}/toggle`).then(({data}) => {
                this.$toast.success(data.message)
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            }).finally(() => {
                this.fetchWebhooks()
            })
        },
        async createOrUpdateWebhook(){
            this.savingWebhook = true
            this.hideError()
            let payload = {...this.webhook}
            let url = `/admin/webhooks`
            if(this.isUpdate){
                url = `/admin/webhooks/${this.webhook.id}`
                payload._method = 'PATCH'
            }
            await this.$axios.post(url, payload).then(({data}) => {
                this.$toast.success(data.message)
                this.fetchWebhooks()
                this.closeCreateOrUpdateWebhookModal();
            }).catch(({ response }) => {
                if (response.status === 422) {
                    this.displayError(response.data);
                } else {
                    this.$toast.error(response.data.message);
                    this.closeCreateOrUpdateWebhookModal();
                }
            }).finally(() => {
                this.savingWebhook = false
            })
        },
        async deleteWebhook(){
            this.showLoader = true
            await this.$axios.delete(`/admin/webhooks/${this.currentWebhook.id}`).then(({data}) => {
                this.$toast.success(data.message)
                this.fetchWebhooks()
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            }).finally(() => {
                this.closeWebhookDeleteConfirmation()
            })
        },
        async sendTest(id){
            await this.$axios.get(`/admin/webhooks/${id}/test`).then(({data}) => {
                this.$toast.success(data.message)
                setTimeout(() => {
                    this.fetchWebhooks()
                }, 4000)
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            })
        }   
    }
}
</script>
