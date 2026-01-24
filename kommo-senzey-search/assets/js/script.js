jQuery(document).ready(function($) {
    'use strict';

    if (typeof kommoSenzeyAjax === 'undefined') {
        console.error('kommoSenzeyAjax לא הוגדר.');
        return;
    }

    var CLIENT_TYPE_FIELD_ID = kommoSenzeyAjax.client_type_field_id || 2083806;
    var PIPELINE_FIELD_ID = kommoSenzeyAjax.pipeline_field_id || 2094550;
    var PIPELINE_FIELD_NAMES = kommoSenzeyAjax.pipeline_field_names || {
        '1374938': 'הנהלת חשבונות',
        '1374940': 'גרפיקה',
        '1374942': 'שירות לקוחות'
    };

    var enumIdToPipelineIdMap = {};
    var pipelineIdToPipelineNameMap = {};

    var $phoneInput = $('#kommo-unified-phone');
    var $searchBtn = $('#kommo-unified-search-btn');
    var $message = $('#kommo-unified-message');
    var $results = $('#kommo-unified-results');
    var $addForm = $('#kommo-add-lead-form-container');
    var $container = $('.kommo-senzey-search-container');
    var $stageSearch = $('#kommo-stage-search');
    var $stageResults = $('#kommo-stage-results');
    var $stageAction = $('#kommo-stage-action');
    var $stageConfirmNote = $('#kommo-stage-confirm-note');
    var historyJustClosed = false;

    // Hide company field initially
    $container.find('#kommo-company-field').hide();

    var PHONE_MIN_LEN = 10;
    var PHONE_MAX_LEN = 12;

    function digitsOnly(s) {
        return (s || '').replace(/[^0-9]/g, '');
    }
    function isPhoneValid() {
        var d = digitsOnly($phoneInput.val());
        return d.length >= PHONE_MIN_LEN && d.length <= PHONE_MAX_LEN;
    }
    function isEmailValid(s) {
        if (!s || typeof s !== 'string') return false;
        var t = s.trim();
        return t.length > 0 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(t);
    }
    function validateEmailField($input) {
        if (!$input || !$input.length) return;
        if ($input.prop('readonly')) {
            $input.removeClass('kommo-email-invalid');
            $input.closest('.kommo-senzey-form-group').find('.kommo-email-error').text('');
            return;
        }
        var v = $input.val().trim();
        var $err = $input.closest('.kommo-senzey-form-group').find('.kommo-email-error');
        if (!v) {
            $input.removeClass('kommo-email-invalid');
            $err.text('');
            return;
        }
        if (isEmailValid(v)) {
            $input.removeClass('kommo-email-invalid');
            $err.text('');
        } else {
            $input.addClass('kommo-email-invalid');
            $err.text('כתובת אימייל לא תקינה');
        }
    }
    function clearEmailValidation() {
        $container.find('#kommo-add-email').removeClass('kommo-email-invalid');
        $container.find('.kommo-email-error').text('');
    }
    function syncPhoneInput() {
        var raw = $phoneInput.val();
        var d = digitsOnly(raw).slice(0, PHONE_MAX_LEN);
        if (d !== raw) {
            var sel = $phoneInput[0].selectionStart;
            $phoneInput.val(d);
            $phoneInput[0].setSelectionRange(Math.min(sel, d.length), Math.min(sel, d.length));
        }
        $searchBtn.prop('disabled', !isPhoneValid());
    }

    function goToStage(n) {
        $stageSearch.hide();
        $stageResults.hide();
        $stageAction.hide();
        $stageConfirmNote.hide();
        if (n === 1) {
            $stageSearch.show();
            $('#kommo-settings-btn').show();
        } else if (n === 2) {
            $stageResults.show();
            $('#kommo-settings-btn').hide();
        } else if (n === 3) {
            $stageAction.show();
            $('#kommo-settings-btn').hide();
        } else if (n === 4) {
            $stageConfirmNote.show();
            $('#kommo-settings-btn').hide();
        }
    }
    function restartFlow() {
        $results.empty();
        $message.hide().empty();
        $addForm.find('input[type="text"], input[type="email"], input[type="tel"], textarea').val('');
        $addForm.find('#kommo-add-pipeline, #kommo-add-status, #kommo-add-client-type').val('');
        $container.find('#kommo-add-contact-id, #kommo-add-company-id, #kommo-add-pipeline-field-enum-id').val('');
        $container.find('#kommo-company-field').hide();
        $container.find('#kommo-add-pipeline').prop('disabled', false);
        $container.find('#kommo-add-lead-form-container').removeData('update-lead-id');
        $('#kommo-add-btn').removeData('is-update').text('הוסף ליד ל-Kommo');
        $container.find('#kommo-add-lead-title').text('➕ הוספת ליד חדש ל-Kommo');
        // Show all fields
        $container.find('.kommo-field-pipeline').show();
        $container.find('.kommo-field-client-type').show();
        $container.find('.kommo-field-name').show();
        $container.find('.kommo-field-phone').show();
        $container.find('.kommo-field-email').show();
        $container.find('.kommo-field-status').show();
        $container.find('.kommo-field-note').show();
        // Unlock all fields
        $container.find('#kommo-add-name').prop('required', true).prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-phone').prop('required', true).prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-email').prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-company').prop('disabled', false);
        $container.find('#kommo-add-client-type').prop('required', true).prop('disabled', false);
        $container.find('#kommo-add-status').prop('disabled', false);
        $container.find('#kommo-add-note').prop('disabled', false);
        $('#kommo-add-message').empty();
        $('#kommo-confirm-note-message').empty();
        $container.find('#kommo-confirm-note-lead-id').val('');
        $container.find('#kommo-confirm-note-edit').val('');
        $container.find('#kommo-confirm-note-status-info').text('*ליד פעיל - לא ניתן לשינוי נציג');
        clearEmailValidation();
        goToStage(1);
    }

    var SETTINGS_KEY = 'kommo_senzey_settings';
    var SEARCH_HISTORY_KEY = 'kommo_search_history';
    
    function getSettings() {
        try {
            var s = localStorage.getItem(SETTINGS_KEY);
            if (s) {
                var o = JSON.parse(s);
                return {
                    pipelines: Array.isArray(o.pipelines) ? o.pipelines : [],
                    defaultStatusId: o.defaultStatusId != null ? o.defaultStatusId : null,
                    defaultStatusPipelineId: o.defaultStatusPipelineId != null ? o.defaultStatusPipelineId : null
                };
            }
        } catch (e) {}
        return { pipelines: [], defaultStatusId: null, defaultStatusPipelineId: null };
    }
    function setSettings(o) {
        try {
            localStorage.setItem(SETTINGS_KEY, JSON.stringify({
                pipelines: o.pipelines || [],
                defaultStatusId: o.defaultStatusId != null ? o.defaultStatusId : null,
                defaultStatusPipelineId: o.defaultStatusPipelineId != null ? o.defaultStatusPipelineId : null
            }));
        } catch (e) {}
    }
    
    function getSearchHistory() {
        try {
            var h = localStorage.getItem(SEARCH_HISTORY_KEY);
            if (h) {
                var arr = JSON.parse(h);
                return Array.isArray(arr) ? arr : [];
            }
        } catch (e) {}
        return [];
    }
    function addToSearchHistory(phone) {
        if (!phone || phone.length < PHONE_MIN_LEN) return;
        var history = getSearchHistory();
        var phoneDigits = digitsOnly(phone);
        // הסר את המספר אם הוא כבר קיים
        history = history.filter(function(p) { return digitsOnly(p) !== phoneDigits; });
        // הוסף את המספר בתחילת הרשימה
        history.unshift(phoneDigits);
        // שמור רק 5 אחרונים
        if (history.length > 5) history = history.slice(0, 5);
        try {
            localStorage.setItem(SEARCH_HISTORY_KEY, JSON.stringify(history));
        } catch (e) {}
    }
    function renderSearchHistory() {
        var history = getSearchHistory();
        var $historyContainer = $('#kommo-search-history');
        if (!$historyContainer.length) return;
        if (history.length === 0) {
            $historyContainer.hide().empty();
            return;
        }
        var html = '<div class="kommo-history-header">חיפושים אחרונים</div><ul class="kommo-history-list">';
        for (var i = 0; i < history.length; i++) {
            var p = history[i];
            html += '<li><button type="button" class="kommo-history-item" data-phone="' + escapeAttr(p) + '">' + escapeHtml(p) + '</button></li>';
        }
        html += '</ul>';
        $historyContainer.html(html);
        $historyContainer.find('.kommo-history-item').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var phone = $(this).data('phone');
            historyJustClosed = true;
            $phoneInput.val(phone);
            syncPhoneInput();
            hideSearchHistory();
            // הסר focus מהשדה כדי למנוע פתיחה מחדש של ה-dropdown
            $phoneInput.blur();
            setTimeout(function() {
                historyJustClosed = false;
            }, 500);
        });
    }
    function showSearchHistory() {
        var history = getSearchHistory();
        var $historyContainer = $('#kommo-search-history');
        if (history.length > 0) {
            renderSearchHistory();
            $historyContainer.show();
        }
    }
    function hideSearchHistory() {
        $('#kommo-search-history').hide();
    }
    function getSettingsPipelines() {
        var p = getSettings().pipelines;
        if (p && p.length) return p.slice();
        return ['1374942', '1374940', '1374938']; // שירות לקוחות, גרפיקה, הנהלת חשבונות
    }

    function escapeHtml(t) {
        if (t == null) return '';
        var s = String(t);
        return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function escapeAttr(t) {
        if (t == null) return '';
        var s = String(t);
        return s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function showMsg(msg, type) {
        type = type || 'info';
        var c = type === 'error' ? 'error' : (type === 'success' ? 'success' : 'info');
        $message.html('<div class="kommo-message ' + c + '">' + escapeHtml(msg) + '</div>').show();
        setTimeout(function() { $message.fadeOut(); }, 5000);
    }

    function getCompanyName(contact) {
        if (!contact) return null;
        if (contact.company_name) return contact.company_name;
        if (contact._embedded && contact._embedded.companies && contact._embedded.companies.length) {
            var c = contact._embedded.companies[0];
            return c.name || c.title || c.company_name || null;
        }
        if (contact.company) return contact.company.name || contact.company.title || null;
        return null;
    }
    function getContactEmail(contact) {
        if (!contact || !contact.custom_fields_values) return '';
        var f = null;
        for (var i = 0; i < contact.custom_fields_values.length; i++) {
            if (contact.custom_fields_values[i].field_code === 'EMAIL') { f = contact.custom_fields_values[i]; break; }
        }
        if (f && f.values && f.values[0] && f.values[0].value) return f.values[0].value;
        return '';
    }
    function getContactClientTypeEnumId(contact) {
        if (!contact || !contact.custom_fields_values) return null;
        var fid = parseInt(CLIENT_TYPE_FIELD_ID, 10);
        for (var i = 0; i < contact.custom_fields_values.length; i++) {
            var x = contact.custom_fields_values[i];
            var xid = x.field_id != null ? parseInt(x.field_id, 10) : NaN;
            if (xid === fid && x.values && x.values[0] && x.values[0].enum_id != null) {
                return parseInt(x.values[0].enum_id, 10);
            }
        }
        return null;
    }
    function getContactPipelineFieldEnumId(contact) {
        if (!contact || !contact.custom_fields_values) return null;
        var fid = parseInt(PIPELINE_FIELD_ID, 10);
        for (var i = 0; i < contact.custom_fields_values.length; i++) {
            var x = contact.custom_fields_values[i];
            var xid = x.field_id != null ? parseInt(x.field_id, 10) : NaN;
            if (xid === fid && x.values && x.values[0] && x.values[0].enum_id != null) {
                return parseInt(x.values[0].enum_id, 10);
            }
        }
        return null;
    }
    function getPipelineEnumIdFromPipelineName(pipelineName) {
        if (!pipelineName) return null;
        var pl = pipelineName.toLowerCase().trim();
        for (var eid in PIPELINE_FIELD_NAMES) {
            var dn = (PIPELINE_FIELD_NAMES[eid] || '').toLowerCase().trim();
            if (pl === dn) return parseInt(eid, 10);
            if (dn && (pl.indexOf(dn) !== -1 || dn.indexOf(pl) !== -1)) return parseInt(eid, 10);
        }
        return null;
    }

    function loadPipelines() {
        var $sel = $container.find('#kommo-add-pipeline');
        if (!$sel.length) return $.Deferred().resolve();
        $sel.html('<option value="">טוען...</option>');
        return $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: { action: 'kommo_get_pipelines', nonce: kommoSenzeyAjax.kommo_nonce }
        }).then(function(r) {
            if (r && r.success && r.data && r.data._embedded && r.data._embedded.pipelines) {
                var list = r.data._embedded.pipelines;
                pipelineIdToPipelineNameMap = {};
                $sel.empty().append('<option value="">בחר pipeline...</option>');
                for (var i = 0; i < list.length; i++) {
                    var p = list[i];
                    pipelineIdToPipelineNameMap[p.id] = p.name;
                    $sel.append('<option value="' + p.id + '">' + escapeHtml(p.name) + '</option>');
                }
                for (var eid in PIPELINE_FIELD_NAMES) {
                    var dname = PIPELINE_FIELD_NAMES[eid];
                    for (var j = 0; j < list.length; j++) {
                        var nm = (list[j].name || '').toLowerCase();
                        var dn = (dname || '').toLowerCase();
                        if (nm === dn || (nm.indexOf(dn) !== -1 || dn.indexOf(nm) !== -1)) {
                            enumIdToPipelineIdMap[eid] = list[j].id;
                            break;
                        }
                    }
                }
            }
        });
    }
    function loadClientTypes() {
        var $sel = $container.find('#kommo-add-client-type');
        if (!$sel.length) return $.Deferred().resolve();
        $sel.html('<option value="">טוען...</option>');
        return $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: { action: 'kommo_get_client_types', nonce: kommoSenzeyAjax.kommo_nonce }
        }).then(function(r) {
            var enums = (r && r.success && r.data) ? (r.data.enums || (r.data._embedded && r.data._embedded.enums)) : null;
            if (enums && enums.length) {
                $sel.empty().append('<option value="">בחר סוג לקוח</option>');
                for (var i = 0; i < enums.length; i++) {
                    var o = enums[i];
                    var id = o.id != null ? o.id : o.enum_id;
                    var txt = (o.value != null ? o.value : (o.label || ''));
                    if (id != null) $sel.append('<option value="' + id + '">' + escapeHtml(txt) + '</option>');
                }
            } else {
                $sel.html('<option value="">לא נמצאו אפשרויות</option>');
            }
        });
    }
    var STATUS_IGNORE_PATTERNS = ['incoming', 'מיון', 'ממתין לתגובה', 'won', 'lost'];
    function shouldIgnoreStatus(name) {
        if (!name) return false;
        var n = String(name).toLowerCase();
        for (var i = 0; i < STATUS_IGNORE_PATTERNS.length; i++) {
            if (n.indexOf(STATUS_IGNORE_PATTERNS[i]) !== -1) return true;
        }
        return false;
    }
    function loadStatuses(pipelineId) {
        var $sel = $container.find('#kommo-add-status');
        if (!$sel.length) return;
        if (!pipelineId) {
            $sel.empty().append('<option value="">בחר pipeline קודם</option>').prop('disabled', true);
            return;
        }
        $sel.html('<option value="">טוען...</option>').prop('disabled', true);
        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: { action: 'kommo_get_statuses', pipeline_id: pipelineId, nonce: kommoSenzeyAjax.kommo_nonce }
        }).then(function(r) {
            if (r && r.success && r.data && r.data._embedded && r.data._embedded.statuses) {
                var list = r.data._embedded.statuses;
                $sel.empty().append('<option value="">בחר נציג...</option>');
                for (var i = 0; i < list.length; i++) {
                    var s = list[i];
                    if (shouldIgnoreStatus(s.name)) continue;
                    $sel.append('<option value="' + s.id + '">' + escapeHtml(s.name) + '</option>');
                }
                $sel.prop('disabled', false);
                var st = getSettings();
                if (st.defaultStatusId != null && st.defaultStatusPipelineId != null && String(st.defaultStatusPipelineId) === String(pipelineId) && $sel.find('option[value="' + st.defaultStatusId + '"]').length) {
                    $sel.val(st.defaultStatusId);
                }
            } else {
                $sel.html('<option value="">לא נמצאו שלבים</option>');
            }
        });
    }

    function applyPipelineFromEnumId(enumId) {
        var $pipe = $container.find('#kommo-add-pipeline');
        var $enum = $container.find('#kommo-add-pipeline-field-enum-id');
        $enum.val(enumId || '');
        var pid = enumId != null ? enumIdToPipelineIdMap[String(enumId)] : null;
        if (pid != null) {
            $pipe.prop('disabled', false).val(pid);
            $pipe.prop('disabled', true);
            loadStatuses(pid);
        }
    }
    function applyPrefillData(prefillName, prefillEmail, prefillClientType) {
        if (prefillName) $container.find('#kommo-add-name').val(prefillName);
        if (prefillEmail) $container.find('#kommo-add-email').val(prefillEmail);
        if (prefillClientType != null && prefillClientType !== '') {
            var $ct = $container.find('#kommo-add-client-type');
            var v = String(prefillClientType);
            if ($ct.find('option[value="' + v.replace(/"/g, '&quot;') + '"]').length) $ct.val(v);
            else {
                var vn = parseInt(v, 10);
                if (!isNaN(vn) && $ct.find('option[value="' + vn + '"]').length) $ct.val(vn);
            }
            // Update company field visibility based on client type
            updateCompanyFieldVisibility();
        }
    }

    function updateCompanyFieldVisibility() {
        var $clientTypeSelect = $container.find('#kommo-add-client-type');
        var $selectedOption = $clientTypeSelect.find('option:selected');
        var clientTypeText = $selectedOption.text().toLowerCase();
        var isPrivate = clientTypeText.includes('פרטי');
        
        if (isPrivate) {
            // Hide company field for private clients
            $container.find('#kommo-company-field').hide();
            $container.find('#kommo-add-company').val('').prop('disabled', true);
        } else {
            // Show company field for non-private clients
            $container.find('#kommo-company-field').show();
            $container.find('#kommo-add-company').prop('disabled', false);
        }
    }

    function showCreateLeadFormFromSelect(phone, enumId, contactId, companyName, companyId, prefillName, prefillEmail, prefillClientType) {
        // Show all fields for new lead creation
        $container.find('.kommo-field-pipeline').show();
        $container.find('.kommo-field-client-type').show();
        $container.find('.kommo-field-name').show();
        $container.find('.kommo-field-phone').show();
        $container.find('.kommo-field-email').show();
        $container.find('.kommo-field-status').show();
        $container.find('.kommo-field-note').show();
        
        // שמור את contactId
        var hasExistingContact = contactId && contactId !== '' && contactId !== '0' && contactId !== 0 && !isNaN(parseInt(contactId, 10));
        $container.find('#kommo-add-contact-id').val(contactId || '');
        $container.find('#kommo-add-company-id').val(companyId || '');
        $container.find('#kommo-add-company').val(companyName || '');
        
        // מספר טלפון - תמיד readonly כי זה מה שהוקלד בהתחלה
        $container.find('#kommo-add-phone').val(phone || '').prop('readonly', true).attr('readonly', 'readonly');
        
        applyPrefillData(prefillName, prefillEmail, prefillClientType);
        
        // Update company field visibility based on client type (after prefill)
        updateCompanyFieldVisibility();
        
        // בדוק אם יש contactId בשדה הנסתר (לאחר מילוי)
        var $contactIdField = $container.find('#kommo-add-contact-id');
        var contactIdValue = $contactIdField.val();
        var hasContactIdInField = contactIdValue && contactIdValue !== '' && contactIdValue !== '0' && contactIdValue !== 0 && !isNaN(parseInt(contactIdValue, 10));
        
        // אם יש contactId (מידע מאיש קשר קיים), חסום עריכה של השדות
        // גם אם יש נתונים שנשלפו (prefillName, prefillEmail, prefillClientType), זה אומר שיש איש קשר קיים
        // הערה: אימייל ריק לא נחשב כנתונים שנשלפו
        var hasPrefilledName = prefillName && typeof prefillName === 'string' && prefillName.trim() !== '';
        var hasPrefilledEmail = prefillEmail && typeof prefillEmail === 'string' && prefillEmail.trim() !== '';
        var hasPrefilledClientType = prefillClientType != null && prefillClientType !== '';
        var hasPrefilledData = hasPrefilledName || hasPrefilledEmail || hasPrefilledClientType;
        
        // אם יש contactId או נתונים שנשלפו (ללא אימייל), חסום עריכה של השדות
        // שדה האימייל יינעל רק אם יש אימייל שנשלף (לא ריק)
        var shouldLockFields = hasExistingContact || hasContactIdInField || hasPrefilledData;
        var shouldLockEmail = hasPrefilledEmail; // נעל אימייל רק אם יש אימייל שנשלף
        
        var $nameField = $container.find('#kommo-add-name');
        var $emailField = $container.find('#kommo-add-email');
        var $clientTypeField = $container.find('#kommo-add-client-type');
        
        if (shouldLockFields) {
            // חסום עריכה של השדות (שם, סוג לקוח)
            $clientTypeField.prop('disabled', true);
            $nameField.prop('readonly', true).attr('readonly', 'readonly').prop('disabled', false);
        } else {
            // אם אין contactId ואין נתונים שנשלפו, השאר את השדות פתוחים לעריכה
            $clientTypeField.prop('disabled', false);
            $nameField.prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        }
        
        // שדה האימייל - נעל רק אם יש אימייל שנשלף
        if (shouldLockEmail) {
            $emailField.prop('readonly', true).attr('readonly', 'readonly').prop('disabled', false);
        } else {
            $emailField.prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        }

        var needPipe = $container.find('#kommo-add-pipeline option').length <= 1;
        var needClient = $container.find('#kommo-add-client-type option').length <= 1;
        var prom = [];
        if (needPipe) prom.push(loadPipelines());
        if (needClient) prom.push(loadClientTypes());

        function done() {
            applyPipelineFromEnumId(enumId);
            applyPrefillData(prefillName, prefillEmail, prefillClientType);
            // מספר טלפון - תמיד readonly כי זה מה שהוקלד בהתחלה
            $container.find('#kommo-add-phone').prop('readonly', true).attr('readonly', 'readonly');
            // שמור על מצב נעול של השדות אם יש contactId או נתונים שנשלפו
            var checkHasExistingContact = contactId && contactId !== '' && contactId !== '0' && contactId !== 0 && !isNaN(parseInt(contactId, 10));
            var $contactIdFieldCheck = $container.find('#kommo-add-contact-id');
            var contactIdValueCheck = $contactIdFieldCheck.val();
            var hasContactIdInFieldCheck = contactIdValueCheck && contactIdValueCheck !== '' && contactIdValueCheck !== '0' && contactIdValueCheck !== 0 && !isNaN(parseInt(contactIdValueCheck, 10));
            // הערה: אימייל ריק לא נחשב כנתונים שנשלפו
            var checkHasPrefilledName = prefillName && typeof prefillName === 'string' && prefillName.trim() !== '';
            var checkHasPrefilledEmail = prefillEmail && typeof prefillEmail === 'string' && prefillEmail.trim() !== '';
            var checkHasPrefilledClientType = prefillClientType != null && prefillClientType !== '';
            var checkHasPrefilledData = checkHasPrefilledName || checkHasPrefilledEmail || checkHasPrefilledClientType;
            
            var shouldLockFieldsCheck = checkHasExistingContact || hasContactIdInFieldCheck || checkHasPrefilledData;
            var shouldLockEmailCheck = checkHasPrefilledEmail; // נעל אימייל רק אם יש אימייל שנשלף
            
            if (shouldLockFieldsCheck) {
                $container.find('#kommo-add-client-type').prop('disabled', true);
                $container.find('#kommo-add-name').prop('readonly', true).attr('readonly', 'readonly').prop('disabled', false);
            }
            
            // שדה האימייל - נעל רק אם יש אימייל שנשלף
            if (shouldLockEmailCheck) {
                $container.find('#kommo-add-email').prop('readonly', true).attr('readonly', 'readonly').prop('disabled', false);
            } else {
                $container.find('#kommo-add-email').prop('readonly', false).removeAttr('readonly').prop('disabled', false);
            }
        }
        if (prom.length) {
            $.when.apply($, prom).always(done);
        } else {
            done();
        }
        var noteFromFirstStage = $container.find('#kommo-unified-note').val() || '';
        $container.find('#kommo-add-note').val(noteFromFirstStage);
        goToStage(3);
        $('html, body').animate({ scrollTop: $stageAction.offset().top - 80 }, 400);
    }

    function showUpdateLeadForm(leadId, pipelineId, statusId, phone, prefillName, prefillEmail, prefillClientType) {
        // Hide all fields except status and note
        $container.find('.kommo-field-pipeline').hide();
        $container.find('.kommo-field-client-type').hide();
        $container.find('.kommo-field-name').hide();
        $container.find('.kommo-field-phone').hide();
        $container.find('.kommo-field-email').hide();
        $container.find('.kommo-field-company').hide();
        
        // Show only status and note
        $container.find('.kommo-field-status').show();
        $container.find('.kommo-field-note').show();
        
        // Keep status and note enabled
        $container.find('#kommo-add-status').prop('disabled', false);
        $container.find('#kommo-add-note').prop('disabled', false);
        
        $container.find('#kommo-add-contact-id').val('');
        $container.find('#kommo-add-company-id').val('');

        var needPipe = $container.find('#kommo-add-pipeline option').length <= 1;
        var prom = [];
        if (needPipe) prom.push(loadPipelines());

        function done() {
            if (pipelineId) {
                $container.find('#kommo-add-pipeline').val(pipelineId);
                loadStatuses(pipelineId);
            }
            setTimeout(function() {
                if (statusId) {
                    $container.find('#kommo-add-status').val(statusId).prop('disabled', false);
                }
            }, 500);
        }
        if (prom.length) {
            $.when.apply($, prom).always(done);
        } else {
            done();
        }
        var noteFromFirstStage = $container.find('#kommo-unified-note').val() || '';
        $container.find('#kommo-add-note').val(noteFromFirstStage);
        $container.find('#kommo-add-lead-form-container').data('update-lead-id', leadId);
        $container.find('#kommo-add-btn').text('עדכן ליד').data('is-update', true);
        $container.find('#kommo-add-lead-title').text('✏️ עדכון ליד ב-Kommo');
        goToStage(3);
        $('html, body').animate({ scrollTop: $stageAction.offset().top - 80 }, 400);
    }

    function handleWaitingForResponseLead(leadId, pipelineId, currentStatusId, note, pipelineName, statusName) {
        // הצג את שלב 4 מיד עם המידע שיש
        showConfirmNoteStageWithAgent(leadId, note, null, null, pipelineId, pipelineName, statusName);
        
        // שלוף את פרטי הליד כדי למצוא את הנציג ב-SELECT ID 1901776
        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: { action: 'kommo_get_lead_details', lead_id: leadId, nonce: kommoSenzeyAjax.kommo_nonce }
        }).done(function(r) {
            var agentName = '';
            var newStatusId = null;
            
            if (r && r.success && r.data) {
                var leadData = r.data;
                // חפש את הנציג ב-SELECT ID 1901776
                if (leadData.custom_fields_values && Array.isArray(leadData.custom_fields_values)) {
                    for (var i = 0; i < leadData.custom_fields_values.length; i++) {
                        var field = leadData.custom_fields_values[i];
                        if (field.field_id === 1901776 && field.values && field.values[0] && field.values[0].value) {
                            agentName = field.values[0].value;
                            break;
                        }
                    }
                }
            }
            
            // אם מצאנו נציג, נחפש את הסטטוס שלו
            if (agentName && agentName.trim() && pipelineId) {
                $.ajax({
                    url: kommoSenzeyAjax.ajaxurl,
                    type: 'POST',
                    data: { action: 'kommo_get_statuses', pipeline_id: pipelineId, nonce: kommoSenzeyAjax.kommo_nonce }
                }).done(function(sr) {
                    if (sr && sr.success && sr.data && sr.data._embedded && sr.data._embedded.statuses) {
                        var statuses = sr.data._embedded.statuses;
                        // חפש סטטוס עם שם זהה לנציג
                        for (var j = 0; j < statuses.length; j++) {
                            if (statuses[j].name === agentName || statuses[j].name.trim() === agentName.trim()) {
                                newStatusId = statuses[j].id;
                                break;
                            }
                        }
                    }
                    
                    // עדכן את הנתונים בשלב 4
                    if (newStatusId) {
                        $container.find('#kommo-confirm-note-lead-id').data('new-status-id', newStatusId);
                    }
                });
            }
        });
    }
    
    function showConfirmNoteStageWithAgent(leadId, note, agentNameFromField, newStatusId, pipelineId, pipelineName, statusName) {
        // נקה נתונים קודמים
        $container.find('#kommo-confirm-note-lead-id').removeData('new-status-id');
        $container.find('#kommo-confirm-note-lead-id').removeData('pipeline-id');
        
        $container.find('#kommo-confirm-note-lead-id').val(leadId);
        if (newStatusId) {
            $container.find('#kommo-confirm-note-lead-id').data('new-status-id', newStatusId);
        }
        if (pipelineId) {
            $container.find('#kommo-confirm-note-lead-id').data('pipeline-id', pipelineId);
        }
        
        // עדכן את ההודעה עם pipeline/status
        var statusInfo = '*ליד פעיל - לא ניתן לשינוי נציג';
        if (pipelineName || statusName) {
            var location = '';
            if (pipelineName && statusName) {
                location = pipelineName + ' → ' + statusName;
            } else {
                location = pipelineName || statusName;
            }
            statusInfo = '*ליד פעיל - לא ניתן לשינוי נציג (' + location + ')';
        }
        $container.find('#kommo-confirm-note-status-info').text(statusInfo);
        
        // נציג את ההערה המקורית תחילה
        $container.find('#kommo-confirm-note-edit').val(note);
        
        // הצג את השלב מיד
        goToStage(4);
        $('html, body').animate({ scrollTop: $stageConfirmNote.offset().top - 80 }, 400);
        
        // שלוף את שם הנציג מההגדרות (ברירת מחדל נציג) - ברקע
        var settings = getSettings();
        if (settings.defaultStatusId != null && settings.defaultStatusPipelineId != null) {
            // נשלוף את שם הנציג מה-API
            $.ajax({
                url: kommoSenzeyAjax.ajaxurl,
                type: 'POST',
                data: { action: 'kommo_get_statuses', pipeline_id: settings.defaultStatusPipelineId, nonce: kommoSenzeyAjax.kommo_nonce }
            }).done(function(r) {
                var agentName = '';
                if (r && r.success && r.data && r.data._embedded && r.data._embedded.statuses) {
                    var statuses = r.data._embedded.statuses;
                    for (var i = 0; i < statuses.length; i++) {
                        if (statuses[i].id === settings.defaultStatusId) {
                            agentName = statuses[i].name || '';
                            break;
                        }
                    }
                }
                
                // הוסף את שם הנציג להערה אם קיים
                if (agentName && agentName.trim()) {
                    var finalNote = 'נציג: ' + agentName + '\n' + note;
                    $container.find('#kommo-confirm-note-edit').val(finalNote);
                }
            });
        }
    }
    
    function showConfirmNoteStage(leadId, note, pipelineName, statusName) {
        // נקה נתונים קודמים
        $container.find('#kommo-confirm-note-lead-id').removeData('new-status-id');
        $container.find('#kommo-confirm-note-lead-id').removeData('pipeline-id');
        
        $container.find('#kommo-confirm-note-lead-id').val(leadId);
        
        // עדכן את ההודעה עם pipeline/status
        var statusInfo = '*ליד פעיל - לא ניתן לשינוי נציג';
        if (pipelineName || statusName) {
            var location = '';
            if (pipelineName && statusName) {
                location = pipelineName + ' → ' + statusName;
            } else {
                location = pipelineName || statusName;
            }
            statusInfo = '*ליד פעיל - לא ניתן לשינוי נציג (' + location + ')';
        }
        $container.find('#kommo-confirm-note-status-info').text(statusInfo);
        
        // נציג את ההערה המקורית תחילה
        $container.find('#kommo-confirm-note-edit').val(note);
        
        // הצג את השלב מיד
        goToStage(4);
        $('html, body').animate({ scrollTop: $stageConfirmNote.offset().top - 80 }, 400);
        
        // שלוף את שם הנציג מההגדרות - ברקע
        var settings = getSettings();
        if (settings.defaultStatusId != null && settings.defaultStatusPipelineId != null) {
            // נשלוף את שם הנציג מה-API
            $.ajax({
                url: kommoSenzeyAjax.ajaxurl,
                type: 'POST',
                data: { action: 'kommo_get_statuses', pipeline_id: settings.defaultStatusPipelineId, nonce: kommoSenzeyAjax.kommo_nonce }
            }).done(function(r) {
                var agentName = '';
                if (r && r.success && r.data && r.data._embedded && r.data._embedded.statuses) {
                    var statuses = r.data._embedded.statuses;
                    for (var i = 0; i < statuses.length; i++) {
                        if (statuses[i].id === settings.defaultStatusId) {
                            agentName = statuses[i].name || '';
                            break;
                        }
                    }
                }
                
                // הוסף את שם הנציג להערה אם קיים
                if (agentName && agentName.trim()) {
                    var finalNote = 'נציג: ' + agentName + '\n' + note;
                    $container.find('#kommo-confirm-note-edit').val(finalNote);
                }
            });
        }
    }
    
    function addNoteToLead(leadId, note) {
        if (!leadId || !note || !note.trim()) {
            var sub = kommoSenzeyAjax.kommo_subdomain || 'plusdesign24';
            var leadUrl = 'https://' + sub + '.kommo.com/leads/detail/' + leadId;
            window.open(leadUrl, '_blank');
            return;
        }
        var sub = kommoSenzeyAjax.kommo_subdomain || 'plusdesign24';
        var leadUrl = 'https://' + sub + '.kommo.com/leads/detail/' + leadId;
        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'kommo_add_lead_note',
                lead_id: leadId,
                note: note,
                nonce: kommoSenzeyAjax.kommo_nonce
            }
        }).always(function() {
            window.open(leadUrl, '_blank');
        });
    }

    function isStatusRequiringUpdate(statusName) {
        if (!statusName) return false;
        var s = String(statusName).toLowerCase();
        return s.indexOf('closed') !== -1 || s.indexOf('won') !== -1 || s.indexOf('closed - won') !== -1 || s.indexOf('מיון') !== -1;
    }
    
    function isStatusWaitingForResponse(statusName) {
        if (!statusName) return false;
        var s = String(statusName).toLowerCase();
        return s.indexOf('ממתין לתגובה') !== -1;
    }
    
    function isStatusAgent(statusName) {
        if (!statusName) return false;
        // אם זה לא WON/LOST/מיון פניות ולא ממתין לתגובה, זה כנראה נציג
        var s = String(statusName).toLowerCase();
        if (s.indexOf('closed') !== -1 || s.indexOf('won') !== -1 || s.indexOf('lost') !== -1 || s.indexOf('מיון') !== -1 || s.indexOf('ממתין לתגובה') !== -1) {
            return false;
        }
        return true;
    }

    function getDepartmentColors(enumId) {
        var eid = String(enumId);
        // 1374938 = הנהלת חשבונות = ירוק
        // 1374940 = גרפיקה = סגול
        // 1374942 = שירות לקוחות = כחול
        if (eid === '1374938') {
            return { border: '#28a745', background: '#f0fff4' }; // ירוק
        } else if (eid === '1374940') {
            return { border: '#9c27b0', background: '#f3e5f5' }; // סגול
        } else if (eid === '1374942') {
            return { border: '#2196F3', background: '#e3f2fd' }; // כחול
        }
        // ברירת מחדל
        return { border: '#667eea', background: '#f8f9fa' };
    }

    function renderKommoResultsBySelect(resultsDiv, contactsBySelect, phone, ref, noResultsMode) {
        ref = ref || { name: '', email: '', clientType: null };
        var html = '<div class="leads-list">';

        var enumIds = getSettingsPipelines();
        for (var k = 0; k < enumIds.length; k++) {
            var eid = String(enumIds[k]);
            var selectData = contactsBySelect[eid];
            var sname = PIPELINE_FIELD_NAMES[eid] || eid;
            var preName = ref.name, preEmail = ref.email, preClient = ref.clientType;
            if (selectData && selectData.contact) {
                preName = selectData.contact.name || preName;
                preEmail = getContactEmail(selectData.contact) || preEmail;
                var ct = getContactClientTypeEnumId(selectData.contact);
                if (ct != null) preClient = ct;
            }

            var colors = getDepartmentColors(eid);
            if (selectData && selectData.leads && selectData.leads.length > 0) {
                var comp = selectData.companyName ? '<br><small style="color:#667eea;margin-top:4px;display:block;">🏢 חברה: ' + escapeHtml(selectData.companyName) + '</small>' : '';
                var sub = kommoSenzeyAjax.kommo_subdomain || 'plusdesign24';
                var lh = '';
                for (var i = 0; i < selectData.leads.length; i++) {
                    var le = selectData.leads[i];
                    var lid = le.id;
                    var pid = le.pipeline_id || 0;
                    var sid = le.status_id || 0;
                    var pname = (le.pipeline_name || '').toString();
                    var snameLead = (le.status_name || '').toString();
                    var statusBlurb = (pname || snameLead) ? '<div class="lead-status-info">📊 ' + (pname && snameLead ? escapeHtml(pname) + ' → ' + escapeHtml(snameLead) : escapeHtml(pname || snameLead)) + '</div>' : '';
                    var leadUrl = 'https://' + sub + '.kommo.com/leads/detail/' + lid;
                    
                    if (isStatusRequiringUpdate(snameLead)) {
                        // WON/LOST/מיון פניות -> שלב 3 (עדכון)
                        lh += '<div class="leads-item"><button type="button" class="kommo-update-lead-btn" data-lead-id="' + lid + '" data-pipeline-id="' + pid + '" data-status-id="' + sid + '" data-prefill-name="' + escapeAttr(preName) + '" data-prefill-email="' + escapeAttr(preEmail) + '" data-prefill-client-type="' + (preClient != null ? preClient : '') + '">עדכן ליד</button>' + statusBlurb + '</div>';
                    } else if (isStatusWaitingForResponse(snameLead)) {
                        // ממתין לתגובה -> שלב 4 עם עדכון סטטוס
                        lh += '<div class="leads-item"><button type="button" class="kommo-waiting-response-btn" data-lead-id="' + lid + '" data-pipeline-id="' + pid + '" data-status-id="' + sid + '" data-pipeline-name="' + escapeAttr(pname) + '" data-status-name="' + escapeAttr(snameLead) + '">פתח ליד</button>' + statusBlurb + '</div>';
                    } else {
                        // נציג -> שלב 4 ללא עדכון סטטוס
                        lh += '<div class="leads-item"><button type="button" class="kommo-open-lead-btn" data-lead-id="' + lid + '" data-lead-url="' + escapeAttr(leadUrl) + '" data-pipeline-name="' + escapeAttr(pname) + '" data-status-name="' + escapeAttr(snameLead) + '">פתח ליד</button>' + statusBlurb + '</div>';
                    }
                }
                html += '<div class="select-action" style="border:2px solid ' + colors.border + ';background:' + colors.background + ';"><strong>' + sname + ':</strong> ';
                html += '<strong>👤 איש קשר: ' + escapeHtml(selectData.contact.name || 'ללא שם') + '</strong>';
                html += '<div style="margin-top:4px;">' + lh + '</div>' + comp + '</div>';
            } else if (selectData && selectData.contact) {
                var comp = selectData.companyName ? '<br><small style="color:#667eea;margin-top:4px;display:block;">🏢 חברה: ' + escapeHtml(selectData.companyName) + '</small>' : '';
                var contactIdValue = (selectData.contact.id != null && selectData.contact.id !== undefined) ? selectData.contact.id : '';
                html += '<div class="select-action" style="border:2px solid ' + colors.border + ';background:' + colors.background + ';"><strong>' + sname + ':</strong> ';
                html += '<strong>👤 איש קשר: ' + escapeHtml(selectData.contact.name || 'ללא שם') + '</strong>';
                html += '<button type="button" class="kommo-create-lead-btn" data-enum-id="' + eid + '" data-contact-id="' + contactIdValue + '" data-company-name="' + escapeAttr(selectData.companyName || '') + '" data-company-id="' + (selectData.companyId || '') + '" data-prefill-name="' + escapeAttr(preName) + '" data-prefill-email="' + escapeAttr(preEmail) + '" data-prefill-client-type="' + (preClient != null ? preClient : '') + '">צור ליד חדש</button>' + comp + '</div>';
            } else {
                html += '<div class="select-action" style="border:2px solid ' + colors.border + ';background:' + colors.background + ';"><strong>' + sname + ':</strong> ';
                html += '<button type="button" class="kommo-create-contact-lead-btn" data-enum-id="' + eid + '" data-prefill-name="' + escapeAttr(preName) + '" data-prefill-email="' + escapeAttr(preEmail) + '" data-prefill-client-type="' + (preClient != null ? preClient : '') + '">צור איש קשר וליד חדש</button></div>';
            }
        }
        html += '</div>';
        resultsDiv.html(html);

        resultsDiv.find('.kommo-create-lead-btn, .kommo-create-contact-lead-btn').on('click', function() {
            var $b = $(this);
            var eid = parseInt($b.data('enum-id'), 10);
            var cid = $b.data('contact-id');
            // ודא ש-cid הוא מספר או null/undefined
            if (cid !== undefined && cid !== null && cid !== '' && cid !== '0') {
                cid = parseInt(cid, 10);
                if (isNaN(cid)) cid = null;
            } else {
                cid = null;
            }
            var cname = ($b.data('company-name') || '').toString();
            var cid2 = $b.data('company-id') || '';
            var pn = ($b.data('prefill-name') || '').toString();
            var pe = ($b.data('prefill-email') || '').toString();
            var pc = $b.data('prefill-client-type');
            showCreateLeadFormFromSelect(phone, eid, cid, cname, cid2, pn, pe, pc);
        });

        resultsDiv.find('.kommo-update-lead-btn').on('click', function() {
            var $b = $(this);
            var lid = parseInt($b.data('lead-id'), 10);
            var pid = parseInt($b.data('pipeline-id'), 10);
            var sid = parseInt($b.data('status-id'), 10);
            var pn = ($b.data('prefill-name') || '').toString();
            var pe = ($b.data('prefill-email') || '').toString();
            var pc = $b.data('prefill-client-type');
            showUpdateLeadForm(lid, pid, sid, phone, pn, pe, pc);
        });

        resultsDiv.find('.kommo-waiting-response-btn').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var $b = $(this);
            var lid = parseInt($b.data('lead-id'), 10);
            var pid = parseInt($b.data('pipeline-id'), 10);
            var sid = parseInt($b.data('status-id'), 10);
            var pipelineName = $b.data('pipeline-name') || '';
            var statusName = $b.data('status-name') || '';
            var note = $container.find('#kommo-unified-note').val() || '';
            if (lid && pid) {
                handleWaitingForResponseLead(lid, pid, sid, note, pipelineName, statusName);
            }
        });

        resultsDiv.find('.kommo-open-lead-btn').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var $b = $(this);
            var lid = parseInt($b.data('lead-id'), 10);
            var leadUrl = $b.data('lead-url') || '';
            var pipelineName = $b.data('pipeline-name') || '';
            var statusName = $b.data('status-name') || '';
            var note = $container.find('#kommo-unified-note').val() || '';
            if (lid && note && note.trim()) {
                showConfirmNoteStage(lid, note, pipelineName, statusName);
            } else if (lid && leadUrl) {
                // אם אין הערה, פשוט פתח את הליד
                window.open(leadUrl, '_blank');
            }
        });
    }

    function displayNoResults(phone) {
        var contactsBySelect = { '1374942': null, '1374940': null, '1374938': null }; // שירות לקוחות, גרפיקה, הנהלת חשבונות
        var ref = { name: '', email: '', clientType: null };
        renderKommoResultsBySelect($results, contactsBySelect, phone, ref, true);
    }

    function displayKommoResults(contacts, phone) {
        var contactsBySelect = { '1374942': null, '1374940': null, '1374938': null }; // שירות לקוחות, גרפיקה, הנהלת חשבונות
        var refContact = null;

        function runContact(contact) {
            return $.ajax({
                url: kommoSenzeyAjax.ajaxurl,
                type: 'POST',
                data: { action: 'kommo_get_leads', nonce: kommoSenzeyAjax.kommo_nonce, contact_id: contact.id }
            }).then(function(r) {
                var leadIds = [];
                if (r && r.success && r.data && r.data.leads) {
                    for (var i = 0; i < r.data.leads.length; i++) {
                        var l = r.data.leads[i];
                        leadIds.push(l.id || l.to_entity_id);
                    }
                }
                var pipelineEnumId = getContactPipelineFieldEnumId(contact);
                if (!pipelineEnumId && leadIds.length > 0) {
                    return $.ajax({
                        url: kommoSenzeyAjax.ajaxurl,
                        type: 'POST',
                        data: { action: 'kommo_get_lead_details', nonce: kommoSenzeyAjax.kommo_nonce, lead_id: leadIds[0] }
                    }).then(function(lr) {
                        if (lr && lr.success && lr.data && lr.data.pipeline_id) {
                            var pname = pipelineIdToPipelineNameMap[lr.data.pipeline_id];
                            if (!pname) {
                                return $.ajax({
                                    url: kommoSenzeyAjax.ajaxurl,
                                    type: 'POST',
                                    data: { action: 'kommo_get_pipelines', nonce: kommoSenzeyAjax.kommo_nonce }
                                }).then(function(pr) {
                                    if (pr && pr.success && pr.data && pr.data._embedded && pr.data._embedded.pipelines) {
                                        var pl = pr.data._embedded.pipelines;
                                        for (var j = 0; j < pl.length; j++) {
                                            pipelineIdToPipelineNameMap[pl[j].id] = pl[j].name;
                                            if (pl[j].id === lr.data.pipeline_id) pname = pl[j].name;
                                        }
                                    }
                                    pipelineEnumId = getPipelineEnumIdFromPipelineName(pname);
                                    return { contact: contact, leadIds: leadIds, pipelineEnumId: pipelineEnumId };
                                });
                            }
                            pipelineEnumId = getPipelineEnumIdFromPipelineName(pname);
                        }
                        return { contact: contact, leadIds: leadIds, pipelineEnumId: pipelineEnumId };
                    });
                }
                if (!pipelineEnumId && leadIds.length === 0) {
                    return $.ajax({
                        url: kommoSenzeyAjax.ajaxurl,
                        type: 'POST',
                        data: { action: 'kommo_get_contact_full', nonce: kommoSenzeyAjax.kommo_nonce, contact_id: contact.id }
                    }).then(function(cr) {
                        if (cr && cr.success && cr.data) pipelineEnumId = getContactPipelineFieldEnumId(cr.data);
                        return { contact: contact, leadIds: leadIds, pipelineEnumId: pipelineEnumId };
                    });
                }
                return { contact: contact, leadIds: leadIds, pipelineEnumId: pipelineEnumId };
            }).catch(function() {
                return { contact: contact, leadIds: [], pipelineEnumId: null };
            });
        }

        function finishDisplay(processed) {
            processed = processed || [];
            for (var i = 0; i < processed.length; i++) {
                var it = processed[i];
                var eid = it.pipelineEnumId;
                if (eid != null && contactsBySelect[String(eid)] !== undefined) {
                    var cname = getCompanyName(it.contact);
                    var compId = (it.contact._embedded && it.contact._embedded.companies && it.contact._embedded.companies[0]) ? it.contact._embedded.companies[0].id : null;
                    contactsBySelect[String(eid)] = {
                        contact: it.contact,
                        leads: (it.leadIds || []).map(function(id) { return { id: id }; }),
                        companyName: cname || '',
                        companyId: compId || ''
                    };
                    if (!refContact) refContact = it.contact;
                }
            }
            function buildRef(c) {
                return { name: c.name || '', email: getContactEmail(c), clientType: getContactClientTypeEnumId(c) };
            }
            var ref = refContact ? buildRef(refContact) : { name: '', email: '', clientType: null };
            function doRender(r) {
                renderKommoResultsBySelect($results, contactsBySelect, phone, r, false);
            }
            if (!refContact) { doRender(ref); return; }
            if (ref.clientType != null) { doRender(ref); return; }
            $.ajax({
                url: kommoSenzeyAjax.ajaxurl,
                type: 'POST',
                data: { action: 'kommo_get_contact_full', nonce: kommoSenzeyAjax.kommo_nonce, contact_id: refContact.id }
            }).then(function(fr) {
                if (fr && fr.success && fr.data) ref = buildRef(fr.data);
                doRender(ref);
            }).catch(function() { doRender(ref); });
        }

        var needPipelines = Object.keys(pipelineIdToPipelineNameMap).length === 0;
        if (needPipelines) {
            loadPipelines().then(function() {
                var prom = [];
                for (var i = 0; i < contacts.length; i++) prom.push(runContact(contacts[i]));
                $.when.apply($, prom).then(function() {
                    var out = [];
                    for (var j = 0; j < arguments.length; j++) out.push(arguments[j]);
                    finishDisplay(out);
                });
            });
        } else {
            var prom = [];
            for (var i = 0; i < contacts.length; i++) prom.push(runContact(contacts[i]));
            if (!prom.length) {
                finishDisplay([]);
                return;
            }
            $.when.apply($, prom).then(function() {
                var out = [];
                for (var j = 0; j < arguments.length; j++) out.push(arguments[j]);
                finishDisplay(out);
            });
        }
    }

    function performSearch() {
        var phone = digitsOnly($phoneInput.val());
        if (!isPhoneValid()) {
            showMsg('הזן מספר טלפון תקין (10–12 ספרות בלבד)', 'error');
            return;
        }
        // שמור את המספר בהיסטוריה
        addToSearchHistory(phone);
        $message.hide().empty();
        goToStage(2);
        
        // יצירת אינדיקטור התקדמות עם אחוזים
        var progressHtml = '<div class="kommo-search-progress" style="padding:30px;text-align:center;">' +
            '<div style="font-size:24px;color:#667eea;margin-bottom:20px;font-weight:600;">🔍 מחפש ב-Kommo...</div>' +
            '<div class="kommo-progress-bar-container" style="width:100%;max-width:400px;margin:0 auto 15px;background:#e0e0e0;border-radius:10px;height:24px;overflow:hidden;position:relative;">' +
            '<div class="kommo-progress-bar" style="width:0%;height:100%;background:linear-gradient(90deg, #667eea 0%, #764ba2 100%);border-radius:10px;transition:width 0.3s ease;position:relative;overflow:hidden;">' +
            '<div style="position:absolute;top:50%;left:50%;transform:translate(-50%, -50%);color:#fff;font-weight:600;font-size:12px;white-space:nowrap;">0%</div>' +
            '</div>' +
            '</div>' +
            '<div class="kommo-progress-text" style="color:#666;font-size:14px;margin-top:10px;">מתחבר לשרת...</div>' +
            '</div>';
        $results.empty().html(progressHtml);
        
        var $progressBar = $results.find('.kommo-progress-bar');
        var $progressText = $results.find('.kommo-progress-text');
        var progressPercent = 0;
        
        // אנימציה של התקדמות
        var progressInterval = setInterval(function() {
            if (progressPercent < 90) {
                progressPercent += Math.random() * 15 + 5;
                if (progressPercent > 90) progressPercent = 90;
                $progressBar.css('width', progressPercent + '%');
                $progressBar.find('div').text(Math.round(progressPercent) + '%');
                
                // עדכון טקסט לפי אחוזים
                if (progressPercent < 30) {
                    $progressText.text('מתחבר לשרת...');
                } else if (progressPercent < 60) {
                    $progressText.text('מחפש אנשי קשר...');
                } else if (progressPercent < 90) {
                    $progressText.text('מעבד תוצאות...');
                }
            }
        }, 300);
        
        $searchBtn.prop('disabled', true).text('🔍 מחפש...');
        // הסתר כפתורי "התחל מחדש" במהלך החיפוש
        $('#kommo-restart-btn, #kommo-restart-from-action, #kommo-restart-from-confirm-note').hide();

        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'kommo_search',
                phone: phone,
                nonce: kommoSenzeyAjax.kommo_nonce,
                pipelines: getSettingsPipelines()
            }
        }).done(function(response) {
            clearInterval(progressInterval);
            // השלמת התקדמות ל-100%
            if ($progressBar.length) {
                $progressBar.css('width', '100%');
                $progressBar.find('div').text('100%');
                $progressText.text('סיום חיפוש...');
            }
            
            setTimeout(function() {
                $searchBtn.prop('disabled', false).text('🔍 חפש ב-Kommo');
                // הצג שוב את כפתורי "התחל מחדש" לאחר סיום החיפוש
                $('#kommo-restart-btn, #kommo-restart-from-action, #kommo-restart-from-confirm-note').show();
                if (response.success && response.data && response.data.processed) {
                    renderKommoResultsBySelect($results, response.data.contactsBySelect || {}, response.data.phone || phone, response.data.ref || { name: '', email: '', clientType: null }, false);
                } else {
                    displayNoResults(phone);
                }
            }, 300);
        }).fail(function(xhr) {
            clearInterval(progressInterval);
            if ($progressBar.length) {
                $progressBar.css('width', '100%');
                $progressBar.css('background', '#dc3545');
                $progressBar.find('div').text('שגיאה');
                $progressText.text('שגיאה בחיפוש');
            }
            
            setTimeout(function() {
                $searchBtn.prop('disabled', false).text('🔍 חפש ב-Kommo');
                // הצג שוב את כפתורי "התחל מחדש" לאחר שגיאה
                $('#kommo-restart-btn, #kommo-restart-from-action, #kommo-restart-from-confirm-note').show();
                var err = 'שגיאה בחיפוש';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) err = xhr.responseJSON.data.message;
                goToStage(1);
                showMsg(err, 'error');
            }, 500);
        });
    }

    $searchBtn.prop('disabled', true);
    syncPhoneInput();
    $searchBtn.on('click', function(e) {
        e.preventDefault();
        performSearch();
    });
    $phoneInput.on('focus click', function(e) {
        // אם ה-dropdown נסגר זה עתה, אל תפתח אותו שוב
        if (historyJustClosed) {
            return;
        }
        // פתח את ההיסטוריה רק אם יש היסטוריה
        var history = getSearchHistory();
        if (history.length > 0) {
            showSearchHistory();
        }
    });
    $phoneInput.on('input paste', function() {
        var $el = $(this);
        setTimeout(function() { syncPhoneInput(); }, 0);
    });
    $phoneInput.on('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            hideSearchHistory();
            if (isPhoneValid()) performSearch();
        } else if (e.key === 'Escape' || e.keyCode === 27) {
            hideSearchHistory();
        }
    });
    // הסתר את ה-dropdown כשלחוץ מחוץ לשדה
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.kommo-phone-input-wrapper').length) {
            hideSearchHistory();
        }
    });

    $(document).on('input blur', '#kommo-add-email', function() {
        validateEmailField($(this));
    });

    $(document).on('change', '#kommo-add-pipeline', function() {
        var pid = $(this).val();
        loadStatuses(pid);
        var $opt = $(this).find('option:selected');
        var pname = $opt.text();
        var enumId = getPipelineEnumIdFromPipelineName(pname);
        if (enumId != null) $container.find('#kommo-add-pipeline-field-enum-id').val(enumId);
    });

    // Show/hide company field based on client type
    $(document).on('change', '#kommo-add-client-type', function() {
        updateCompanyFieldVisibility();
    });

    function addLead() {
        var $btn = $('#kommo-add-btn');
        var isUpdate = $btn.data('is-update') === true;
        var leadId = $container.find('#kommo-add-lead-form-container').data('update-lead-id');
        
        var pipelineId = $container.find('#kommo-add-pipeline').val();
        var statusId = $container.find('#kommo-add-status').val();
        var note = $container.find('#kommo-add-note').val().trim();

        if (!pipelineId || !statusId) { showMsg('Pipeline ו-Status נדרשים', 'error'); return; }

        if (isUpdate && leadId) {
            $btn.prop('disabled', true).text('מעדכן...');
            $('#kommo-add-message').html('<div style="color:#667eea;">מעדכן ליד...</div>');

            $.ajax({
                url: kommoSenzeyAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'kommo_update_lead',
                    lead_id: leadId,
                    pipeline_id: pipelineId,
                    status_id: statusId,
                    note: note,
                    nonce: kommoSenzeyAjax.kommo_nonce
                }
            }).done(function(response) {
                $btn.prop('disabled', false).text('עדכן ליד');
                if (response.success) {
                    $('#kommo-add-message').html('<div style="color:#28a745;font-weight:bold;">✅ ' + (response.data && response.data.message ? response.data.message : 'ליד עודכן בהצלחה!') + '</div>');
                    if (response.data && response.data.lead_url) {
                        // מעבר ישר לקישור של הליד
                        window.location.href = response.data.lead_url;
                    } else {
                        setTimeout(function() { restartFlow(); }, 3000);
                    }
                } else {
                    $('#kommo-add-message').html('<div style="color:#dc3545;">❌ ' + (response.data && response.data.message ? response.data.message : 'שגיאה בעדכון ליד') + '</div>');
                }
            }).fail(function(xhr) {
                $btn.prop('disabled', false).text('עדכן ליד');
                var err = 'שגיאה בחיבור לשרת';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) err = xhr.responseJSON.data.message;
                $('#kommo-add-message').html('<div style="color:#dc3545;">❌ ' + err + '</div>');
            });
            return;
        }

        var name = $container.find('#kommo-add-name').val().trim();
        var phone = $container.find('#kommo-add-phone').val().trim();
        var email = $container.find('#kommo-add-email').val().trim();
        var company = $container.find('#kommo-add-company').val().trim();
        var clientType = $container.find('#kommo-add-client-type').val();
        var contactId = $container.find('#kommo-add-contact-id').val();
        var companyId = $container.find('#kommo-add-company-id').val();
        var pipelineFieldEnumId = $container.find('#kommo-add-pipeline-field-enum-id').val();

        if (!name || !phone) { showMsg('שם ומספר טלפון נדרשים', 'error'); return; }
        if (!clientType) { showMsg('סוג לקוח נדרש', 'error'); return; }
        if (email && !isEmailValid(email)) { showMsg('יש להזין כתובת אימייל תקינה', 'error'); return; }

        $btn.prop('disabled', true).text('מוסיף...');
        $('#kommo-add-message').html('<div style="color:#667eea;">מוסיף ליד...</div>');

        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'kommo_add_lead',
                name: name,
                phone: phone,
                email: email,
                company: company,
                client_type: clientType,
                pipeline_id: pipelineId,
                status_id: statusId,
                pipeline_field_enum_id: pipelineFieldEnumId,
                note: note,
                contact_id: contactId,
                company_id: companyId,
                nonce: kommoSenzeyAjax.kommo_nonce
            }
        }).done(function(response) {
            $btn.prop('disabled', false).text('הוסף ליד ל-Kommo');
            if (response.success) {
                $('#kommo-add-message').html('<div style="color:#28a745;font-weight:bold;">✅ ' + (response.data && response.data.message ? response.data.message : 'ליד נוסף בהצלחה!') + '</div>');
                if (response.data && response.data.lead_url) {
                    // מעבר ישר לקישור של הליד
                    window.location.href = response.data.lead_url;
                } else {
                    setTimeout(function() { restartFlow(); }, 3000);
                }
            } else {
                $('#kommo-add-message').html('<div style="color:#dc3545;">❌ ' + (response.data && response.data.message ? response.data.message : 'שגיאה בהוספת ליד') + '</div>');
            }
        }).fail(function(xhr) {
            $btn.prop('disabled', false).text('הוסף ליד ל-Kommo');
            var err = 'שגיאה בחיבור לשרת';
            if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) err = xhr.responseJSON.data.message;
            $('#kommo-add-message').html('<div style="color:#dc3545;">❌ ' + err + '</div>');
        });
    }
    $(document).on('click', '#kommo-add-btn', function(e) {
        e.preventDefault();
        addLead();
    });
    $(document).on('click', '#kommo-cancel-add-btn', function(e) {
        e.preventDefault();
        // Show all fields when canceling
        $container.find('.kommo-field-pipeline').show();
        $container.find('.kommo-field-client-type').show();
        $container.find('.kommo-field-name').show();
        $container.find('.kommo-field-phone').show();
        $container.find('.kommo-field-email').show();
        $container.find('.kommo-field-status').show();
        $container.find('.kommo-field-note').show();
        // Unlock all fields when canceling
        $container.find('#kommo-add-name').prop('required', true).prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-phone').prop('required', true).prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-email').prop('readonly', false).removeAttr('readonly').prop('disabled', false);
        $container.find('#kommo-add-company').prop('disabled', false);
        $container.find('#kommo-add-client-type').prop('required', true).prop('disabled', false);
        // Update company field visibility based on client type
        updateCompanyFieldVisibility();
        $container.find('#kommo-add-pipeline').prop('disabled', false);
        $container.find('#kommo-add-status').prop('disabled', false);
        $container.find('#kommo-add-note').prop('disabled', false);
        $container.find('#kommo-add-lead-form-container').removeData('update-lead-id');
        $('#kommo-add-btn').removeData('is-update').text('הוסף ליד ל-Kommo');
        $container.find('#kommo-add-lead-title').text('➕ הוספת ליד חדש ל-Kommo');
        goToStage(2);
    });
    $(document).on('click', '#kommo-restart-btn, #kommo-restart-from-action, #kommo-restart-from-confirm-note', function(e) {
        e.preventDefault();
        restartFlow();
    });
    
    $(document).on('click', '#kommo-confirm-note-send-btn', function(e) {
        e.preventDefault();
        var leadId = parseInt($container.find('#kommo-confirm-note-lead-id').val(), 10);
        var note = $container.find('#kommo-confirm-note-edit').val().trim();
        var newStatusId = $container.find('#kommo-confirm-note-lead-id').data('new-status-id');
        var pipelineId = $container.find('#kommo-confirm-note-lead-id').data('pipeline-id');
        
        if (leadId && note) {
            // אם יש newStatusId, עדכן את הסטטוס לפני הוספת ההערה
            if (newStatusId && pipelineId) {
                updateLeadStatusAndAddNote(leadId, pipelineId, newStatusId, note);
            } else {
                addNoteToLead(leadId, note);
            }
        } else if (leadId) {
            var sub = kommoSenzeyAjax.kommo_subdomain || 'plusdesign24';
            var leadUrl = 'https://' + sub + '.kommo.com/leads/detail/' + leadId;
            window.open(leadUrl, '_blank');
        }
    });
    
    function updateLeadStatusAndAddNote(leadId, pipelineId, statusId, note) {
        // עדכן את הסטטוס של הליד
        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: {
                action: 'kommo_update_lead',
                lead_id: leadId,
                pipeline_id: pipelineId,
                status_id: statusId,
                note: '',
                nonce: kommoSenzeyAjax.kommo_nonce
            }
        }).done(function(response) {
            // אחרי עדכון הסטטוס, הוסף את ההערה
            if (response.success) {
                addNoteToLead(leadId, note);
            } else {
                // אם עדכון הסטטוס נכשל, נסה להוסיף את ההערה בכל מקרה
                addNoteToLead(leadId, note);
            }
        }).fail(function() {
            // אם עדכון הסטטוס נכשל, נסה להוסיף את ההערה בכל מקרה
            addNoteToLead(leadId, note);
        });
    }
    
    $(document).on('click', '#kommo-cancel-confirm-note-btn', function(e) {
        e.preventDefault();
        goToStage(2);
        $('html, body').animate({ scrollTop: $stageResults.offset().top - 80 }, 400);
    });

    var $overlay = $('#kommo-settings-overlay');
    var $popup = $('#kommo-settings-popup');
    var $defStatus = $('#kommo-set-default-status');
    function openSettings() {
        var st = getSettings();
        $container.find('input[name="kommo-set-pipeline"]').prop('checked', false);
        var p = st.pipelines || [];
        for (var i = 0; i < p.length; i++) {
            $container.find('input[name="kommo-set-pipeline"][value="' + p[i] + '"]').prop('checked', true);
        }
        $defStatus.empty().append('<option value="">— ללא ברירת מחדל —</option>').append('<option value="_loading" disabled>טוען שלבים...</option>');
        $overlay.show();
        $popup.show();
        var $btn = $('#kommo-settings-btn');
        if ($btn.length) {
            var r = $btn[0].getBoundingClientRect();
            $popup.css({ top: (r.bottom + 6) + 'px', left: r.left + 'px' });
        }
        $.ajax({
            url: kommoSenzeyAjax.ajaxurl,
            type: 'POST',
            data: { action: 'kommo_get_pipelines', nonce: kommoSenzeyAjax.kommo_nonce }
        }).then(function(r) {
            if (!r || !r.success || !r.data || !r.data._embedded || !r.data._embedded.pipelines) {
                $defStatus.find('option[value="_loading"]').remove();
                return;
            }
            var pl = r.data._embedded.pipelines;
            var opts = [];
            var proms = [];
            for (var j = 0; j < pl.length; j++) {
                var pipe = pl[j];
                var pname = (pipe.name || '').toLowerCase();
                if (pname.indexOf('בוט') !== -1 || pname.indexOf('bot') !== -1) continue;
                (function(pipe) {
                    proms.push($.ajax({
                        url: kommoSenzeyAjax.ajaxurl,
                        type: 'POST',
                        data: { action: 'kommo_get_statuses', pipeline_id: pipe.id, nonce: kommoSenzeyAjax.kommo_nonce }
                    }).then(function(sr) {
                        if (sr && sr.success && sr.data && sr.data._embedded && sr.data._embedded.statuses) {
                            var sl = sr.data._embedded.statuses;
                            for (var k = 0; k < sl.length; k++) {
                                var s = sl[k];
                                if (shouldIgnoreStatus(s.name)) continue;
                                opts.push({ pid: pipe.id, pname: pipe.name, sid: s.id, sname: s.name });
                            }
                        }
                    }));
                })(pipe);
            }
            $.when.apply($, proms).always(function() {
                $defStatus.find('option[value="_loading"]').remove();
                for (var i = 0; i < opts.length; i++) {
                    var o = opts[i];
                    var v = o.pid + ':' + o.sid;
                    $defStatus.append('<option value="' + escapeAttr(v) + '">' + escapeHtml(o.sname) + ' (' + escapeHtml(o.pname) + ')</option>');
                }
                var def = st.defaultStatusId != null && st.defaultStatusPipelineId != null ? (st.defaultStatusPipelineId + ':' + st.defaultStatusId) : '';
                $defStatus.find('option').each(function() {
                    if ($(this).val() === def) { $defStatus.val(def); return false; }
                });
            });
        });
    }
    function closeSettings() {
        $overlay.hide();
        $popup.hide();
    }
    function saveSettings() {
        var pipelines = [];
        $container.find('input[name="kommo-set-pipeline"]:checked').each(function() {
            pipelines.push($(this).val());
        });
        var defVal = $defStatus.val();
        var defaultStatusId = null;
        var defaultStatusPipelineId = null;
        if (defVal && defVal.indexOf(':') !== -1) {
            var parts = defVal.split(':');
            defaultStatusPipelineId = parseInt(parts[0], 10);
            defaultStatusId = parseInt(parts[1], 10);
        }
        setSettings({ pipelines: pipelines, defaultStatusId: defaultStatusId, defaultStatusPipelineId: defaultStatusPipelineId });
        closeSettings();
        showMsg('ההגדרות נשמרו', 'success');
    }
    $(document).on('click', '#kommo-settings-btn', openSettings);
    $(document).on('click', '#kommo-settings-close', closeSettings);
    $(document).on('click', '#kommo-settings-cancel', closeSettings);
    $(document).on('click', '#kommo-settings-save', saveSettings);
    $overlay.on('click', function() {
        closeSettings();
    });
});
