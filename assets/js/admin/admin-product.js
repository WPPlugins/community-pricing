jQuery(document).ready(function($){
    if (typeof cmmpr_admin_i18n === 'undefined') {
        return;
    }

    var $start = $('#_cmmpr_promotion_start_date');
    var $end   = $('#_cmmpr_promotion_end_date');
    var $group = $('.cmmpr_options_group');

    function showError(message){
        $group.find('.cmmpr-date-error').remove();
        var $notice = $('<div/>', {
            class: 'notice notice-error is-dismissible cmmpr-date-error',
            html: '<p>'+message+'</p>'
        });
        $group.prepend($notice);
    }
    function clearError(){
        $group.find('.cmmpr-date-error').remove();
    }
    function validate(){
        var startVal = $start.val();
        var endVal   = $end.val();
        if( startVal && !endVal ){
            showError(cmmpr_admin_i18n.end_required);
            return;
        }
        if( endVal && !startVal ){
            showError(cmmpr_admin_i18n.start_required);
            return;
        }
        if( startVal && endVal ){
            var start = new Date(startVal);
            var end   = new Date(endVal);
            if( isNaN(start.getTime()) || isNaN(end.getTime()) ){
                showError(cmmpr_admin_i18n.invalid_dates);
                return;
            }
            if( end <= start ){
                showError(cmmpr_admin_i18n.end_after);
                return;
            }
        }
        clearError();
    }
    $start.on('change', validate);
    $end.on('change', validate);
    validate();
});
