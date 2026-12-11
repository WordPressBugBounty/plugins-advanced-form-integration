/**
 * Advanced Form Integration - "usercom" (Positive User / User.com) action component.
 * Loaded on demand by adfoinComponentLoader.loadPlatform("usercom").
 *
 * The Pro component ("usercompro") reuses this definition with extra fields
 * loaded from the account (custom attributes) — see usercompro-component.js.
 */

window.adfoinUsercomComponent = function (name, standardFields, fieldsAction) {
    return {
        props: ["trigger", "action", "fielddata"],
        data: function () {
            return {
                listLoading: false,
                fieldsLoading: false,
                listError: '',
                fields: standardFields.slice()
            };
        },
        methods: {
            getLists: function () {
                var that = this;
                this.listError = '';
                if (!this.fielddata.credId) {
                    this.$set(this.fielddata, 'lists', {});
                    return;
                }
                this.listLoading = true;
                jQuery.post(ajaxurl, { action: 'adfoin_get_usercom_lists', credId: this.fielddata.credId, _nonce: adfoin.nonce }, function (response) {
                    if (response && response.success) {
                        that.$set(that.fielddata, 'lists', response.data || {});
                    } else {
                        that.$set(that.fielddata, 'lists', {});
                        that.listError = (response && response.data && response.data.message) ? response.data.message : '';
                    }
                }).always(function () { that.listLoading = false; });
            },
            getFields: function () {
                var that = this;
                this.fields = standardFields.slice();
                if (!fieldsAction || !this.fielddata.credId) {
                    return;
                }
                this.fieldsLoading = true;
                jQuery.post(ajaxurl, { action: fieldsAction, credId: this.fielddata.credId, _nonce: adfoin.nonce }, function (response) {
                    if (response && response.success && Array.isArray(response.data)) {
                        response.data.forEach(function (single) {
                            that.fields.push({ type: 'text', value: single.key, title: single.value, task: ['add_contact'], required: false, description: single.description || '' });
                        });
                    }
                }).always(function () { that.fieldsLoading = false; });
            },
            refresh: function () {
                this.getLists();
                this.getFields();
            }
        },
        mounted: function () {
            var defaults = { credId: '', listId: '', lists: {} };
            var that = this;
            Object.keys(defaults).forEach(function (k) {
                if (typeof that.fielddata[k] === 'undefined') {
                    that.$set(that.fielddata, k, defaults[k]);
                }
            });
            if (this.fielddata.credId) {
                this.refresh();
            }
        },
        watch: {
            'fielddata.credId': function (n, o) { if (n !== o) this.refresh(); }
        },
        template: '#' + name + '-action-template'
    };
};

window.adfoinUsercomStandardFields = [
    { type: 'text', value: 'email', title: 'Email', task: ['add_contact'], required: true, description: 'An existing contact with this email is updated.' },
    { type: 'text', value: 'firstName', title: 'First Name', task: ['add_contact'], required: false },
    { type: 'text', value: 'lastName', title: 'Last Name', task: ['add_contact'], required: false },
    { type: 'text', value: 'phone', title: 'Phone', task: ['add_contact'], required: false }
];

Vue.component('usercom', window.adfoinUsercomComponent('usercom', window.adfoinUsercomStandardFields, ''));
