/**
 * Advanced Form Integration - "maileon" action component.
 * Standard fields plus any custom mappings saved before the Pro split.
 */

Vue.component('maileon', {
    props: ["trigger", "action", "fielddata"],
    data: function () {
        return {
            fieldLoading: false,
            credentialLoading: false,
            credentialError: '',
            fieldError: '',
            requestVersion: 0,
            credentialsList: [],
            fields: [],
            legacyCustomFields: Object.keys(this.fielddata).filter(function (key) {
                return key.indexOf('custom__') === 0 &&
                    this.fielddata[key] !== '' && this.fielddata[key] !== null;
            }, this)
        };
    },
    methods: {
        fetchCredentials: function () {
            var that = this;
            this.credentialLoading = true;
            this.credentialError = '';

            jQuery.post(ajaxurl, {
                action: 'adfoin_get_maileon_credentials',
                _nonce: adfoin.nonce
            }, function (response) {
                if (response.success && Array.isArray(response.data)) {
                    that.credentialsList = response.data;
                    if (that.credentialsList.length > 0 && !that.fielddata.credId) {
                        that.fielddata.credId = that.credentialsList[0].id;
                    }
                    if (that.fielddata.credId) {
                        that.getFields();
                    }
                } else {
                    that.credentialError = that.errorMessage(response);
                }
            }).fail(function () {
                that.credentialError = 'Could not load Maileon accounts. Please try again.';
            }).always(function () {
                that.credentialLoading = false;
            });
        },
        getFields: function () {
            var that = this;
            var version = ++this.requestVersion;
            this.fields = [];
            this.fieldError = '';
            this.fieldLoading = false;
            if (!this.fielddata.credId) return;

            this.fieldLoading = true;
            jQuery.post(ajaxurl, {
                action: 'adfoin_get_maileon_fields',
                _nonce: adfoin.nonce,
                credId: this.fielddata.credId,
                customFields: this.legacyCustomFields
            }, function (response) {
                if (version !== that.requestVersion) return;
                if (!response.success || !Array.isArray(response.data)) {
                    that.fieldError = that.errorMessage(response);
                    return;
                }
                that.fields = response.data.map(function (field) {
                    return {
                        type: 'text', value: field.key, title: field.value,
                        task: ['subscribe'], required: !!field.required,
                        description: field.description || ''
                    };
                });
            }).fail(function () {
                if (version === that.requestVersion) {
                    that.fieldError = 'Could not load Maileon fields. Please try again.';
                }
            }).always(function () {
                if (version === that.requestVersion) that.fieldLoading = false;
            });
        },
        handleAccountChange: function () {
            this.getFields();
        },
        errorMessage: function (response) {
            var data = response && response.data;
            return typeof data === 'string' ? data :
                (data && data.message) || 'Could not load Maileon data. Check the account settings.';
        }
    },
    mounted: function () {
        var defaults = { permission: '1', doi: '', doiplus: '', update: '', credId: '' };
        Object.keys(defaults).forEach(key => {
            if (typeof this.fielddata[key] === 'undefined') {
                this.fielddata[key] = defaults[key];
            }
        });
        this.fetchCredentials();
    },
    template: '#maileon-action-template'
});
