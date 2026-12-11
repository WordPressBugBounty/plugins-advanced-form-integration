/**
 * Advanced Form Integration - "successai" action component.
 * Loaded on demand by adfoinComponentLoader.loadPlatform("successai").
 */

if (typeof window.adfoinSuccessaiComponent !== 'function') {
    window.adfoinSuccessaiFields = [
        { value: 'email',        title: 'Email',        required: true },
        { value: 'first_name',   title: 'First Name' },
        { value: 'last_name',    title: 'Last Name' },
        { value: 'company_name', title: 'Company Name' },
        { value: 'website',      title: 'Website' },
        { value: 'location',     title: 'Location' }
    ];

    window.adfoinSuccessaiComponent = function (name, extraFields, withCustomVariables) {
        return {
            props: ['trigger', 'action', 'fielddata'],
            data: function () {
                return {
                    credLoading: false,
                    campaignLoading: false,
                    campaignError: '',
                    credentialsList: [],
                    campaigns: {},
                    fields: window.adfoinSuccessaiFields.concat(extraFields || []).map(function (f) {
                        return { type: f.type || 'text', value: f.value, title: f.title, task: ['add_lead'], required: !!f.required };
                    })
                };
            },
            methods: {
                getCredentials: function () {
                    var that = this;
                    this.credLoading = true;
                    jQuery.post(ajaxurl, { action: 'adfoin_get_successai_credentials', _nonce: adfoin.nonce }, function (response) {
                        that.credLoading = false;
                        if (response && response.success && Array.isArray(response.data)) {
                            that.credentialsList = response.data;
                        }
                    }).fail(function () { that.credLoading = false; });
                },
                getCampaigns: function () {
                    var that = this;
                    this.campaigns = {};
                    this.campaignError = '';
                    if (!this.fielddata.credId) {
                        return;
                    }
                    this.campaignLoading = true;
                    jQuery.post(ajaxurl, { action: 'adfoin_get_successai_campaigns', credId: this.fielddata.credId, _nonce: adfoin.nonce }, function (response) {
                        that.campaignLoading = false;
                        if (response && response.success) {
                            that.campaigns = response.data || {};
                        } else {
                            that.campaignError = (response && typeof response.data === 'string') ? response.data : 'Could not load campaigns.';
                        }
                    }).fail(function () {
                        that.campaignLoading = false;
                        that.campaignError = 'Could not load campaigns.';
                    });
                },
                addCustomVariable: function () {
                    this.fielddata.customVariables.push({ key: '', value: '' });
                },
                removeCustomVariable: function (index) {
                    this.fielddata.customVariables.splice(index, 1);
                }
            },
            watch: {
                'fielddata.credId': function (n, o) { if (n !== o) { this.getCampaigns(); } }
            },
            mounted: function () {
                var that = this;
                var defaults = { credId: '', campaign: '' };
                if (withCustomVariables) {
                    defaults.customVariables = [];
                }
                Object.keys(defaults).forEach(function (k) {
                    if (typeof that.fielddata[k] === 'undefined') {
                        that.$set(that.fielddata, k, defaults[k]);
                    }
                });
                if (withCustomVariables && !Array.isArray(this.fielddata.customVariables)) {
                    this.$set(this.fielddata, 'customVariables', []);
                }
                this.getCredentials();
                this.getCampaigns();
            },
            template: '#' + name + '-action-template'
        };
    };
}

Vue.component('successai', window.adfoinSuccessaiComponent('successai', [], false));
