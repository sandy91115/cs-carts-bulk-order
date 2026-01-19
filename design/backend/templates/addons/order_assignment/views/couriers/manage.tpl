

{capture name="mainbox"}

<form action="{""|fn_url}" method="post" name="couriers_form">

<div class="items-container">
    {if $couriers}
        <div class="table-responsive-wrapper">
            <table class="table table-middle table-striped">
                <thead>
                    <tr>
                        <th width="20%">{__("name")}</th>
                        <th width="15%">{__("email")}</th>
                        <th width="12%">{__("phone")}</th>
                        <th width="10%">{__("order_assignment.vehicle_type")}</th>
                        <th width="10%">{__("order_assignment.daily_capacity")}</th>
                        <th width="10%">{__("order_assignment.current_assigned")}</th>
                        <th width="8%">{__("status")}</th>
                        <th width="15%" class="right">{__("actions")}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $couriers as $courier}
                        <tr>
                            <td data-th="{__("name")}">
                                <strong>{$courier.name}</strong>
                                {if $courier.is_on_leave == 'Y'}
                                    <br/><span class="label label-warning">{__("order_assignment.on_leave")}</span>
                                {/if}
                            </td>
                            <td data-th="{__("email")}">
                                {$courier.email|default:"-"}
                            </td>
                            <td data-th="{__("phone")}">
                                {$courier.phone|default:"-"}
                            </td>
                            <td data-th="{__("order_assignment.vehicle_type")}">
                                <span class="badge">{$courier.vehicle_type}</span>
                            </td>
                            <td data-th="{__("order_assignment.daily_capacity")}">
                                <strong>{$courier.daily_capacity}</strong>
                            </td>
                            <td data-th="{__("order_assignment.current_assigned")}">
                                {assign var="utilization" value=$courier.current_assigned_count/$courier.daily_capacity*100}
                                <span class="{if $courier.current_assigned_count >= $courier.daily_capacity}text-danger{elseif $utilization > 80}text-warning{else}text-success{/if}">
                                    <strong>{$courier.current_assigned_count}</strong>
                                </span>
                                <div class="progress progress-small">
                                    <div class="bar {if $utilization >= 100}bar-danger{elseif $utilization > 80}bar-warning{else}bar-success{/if}" 
                                         style="width: {$utilization|number_format:0}%"></div>
                                </div>
                            </td>
                            <td data-th="{__("status")}">
                                {if $courier.status == 'A'}
                                    <span class="label label-success">{__("active")}</span>
                                {else}
                                    <span class="label">{__("disabled")}</span>
                                {/if}
                            </td>
                            <td class="right" data-th="{__("actions")}">
                                <div class="hidden-tools btn-group">
                                    <a href="{"couriers.update?courier_id=`$courier.courier_id`"|fn_url}" 
                                       class="btn btn-sm">
                                        <i class="icon-edit"></i>
                                        {__("edit")}
                                    </a>
                                    <a href="{"couriers.m_delete?courier_id=`$courier.courier_id`"|fn_url}" 
                                       class="btn btn-sm btn-danger cm-confirm" 
                                       data-ca-confirm-text="{__("delete_confirmation")}">
                                        <i class="icon-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>

        {include file="common/pagination.tpl" search=$search}
    {else}
        <p class="no-items">{__("no_data")}</p>
    {/if}
</div>

{capture name="adv_buttons"}
    <a href="{"couriers.update"|fn_url}" class="btn btn-primary">
        <i class="icon-plus"></i>
        {__("order_assignment.add_courier")}
    </a>
    <a href="{"order_assignment.manage"|fn_url}" class="btn">
        <i class="icon-arrow-left"></i>
        {__("back")}
    </a>
{/capture}

</form>

{/capture}

{include file="common/mainbox.tpl" 
    title=__("order_assignment.couriers") 
    content=$smarty.capture.mainbox
    adv_buttons=$smarty.capture.adv_buttons}