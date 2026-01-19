<form action="{""|fn_url}" method="post" name="assignment_form" class="form-horizontal">
    <input type="hidden" name="order_id" value="{$order.order_id}" />

    <div class="control-group">
        <label class="control-label" for="courier_id">{__("order_assignment.select_courier")}:</label>
        <div class="controls">
            <select name="courier_id" id="courier_id" class="input-large">
                <option value="">{__("order_assignment.auto_assign")}</option>
                {foreach $couriers as $courier}
                    <option value="{$courier.courier_id}">
                        {$courier.name} ({__("order_assignment.available")}: {$courier.available_capacity}/{$courier.daily_capacity})
                    </option>
                {/foreach}
            </select>
        </div>
    </div>

    <div class="control-group">
        <label class="control-label" for="notes">{__("notes")}:</label>
        <div class="controls">
            <textarea name="notes" id="notes" class="input-large" rows="3" placeholder="{__("order_assignment.optional_notes")}"></textarea>
        </div>
    </div>

    <div class="buttons-container">
        {include file="buttons/button.tpl"
            but_text=__("order_assignment.assign")
            but_role="submit"
            but_name="dispatch[order_assignment.assign_single]"
            but_meta="btn-primary"}
        {include file="buttons/button.tpl"
            but_text=__("cancel")
            but_role="button"
            but_meta="btn"}
    </div>
</form>
