<textarea id="{{serial}}-alt" name="alt" data-alt-text rows="5"
    aria-describedby="{{serial}}-alt-feedback" placeholder="{{__ 'Briefly describe the visual content.'}}">
{{alt}}</textarea>
<div id="{{serial}}-alt-feedback" class="alt-text-feedback">
    <span data-role="alt-text-limit" hidden>{{__ 'Character limit reached'}}</span>
    <span class="alt-text-counter"><span data-role="alt-text-count">0</span> / 200</span>
</div>
