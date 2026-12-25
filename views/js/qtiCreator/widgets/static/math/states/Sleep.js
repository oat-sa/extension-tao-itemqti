define(['taoQtiItem/qtiCreator/widgets/states/factory', 'taoQtiItem/qtiCreator/widgets/static/states/Sleep'], function(stateFactory, SleepState){
    
    var MathStateSleep = stateFactory.extend(SleepState, function(){}, function(){});
    
    MathStateSleep.prototype.shouldActivate = function () {
        return this.widget.$container.parents('[data-html-editable][contenteditable="true"]').length > 0;
    };
    return MathStateSleep;
});