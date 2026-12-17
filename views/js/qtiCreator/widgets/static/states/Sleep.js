define(['taoQtiItem/qtiCreator/widgets/states/factory', 'taoQtiItem/qtiCreator/widgets/states/Sleep'], function(stateFactory, SleepState){
    
    var StaticStateSleep = stateFactory.extend(SleepState, function(){
        
        var _widget = this.widget;
        var self = this;
        
        _widget.$container.on('click.qti-widget.sleep', function(e){
            if (typeof self.shouldActivate === 'function' && !self.shouldActivate(e)) {
                return;
            }
            e.stopPropagation();
            _widget.changeState('active');
        });
        
    }, function(){
        
        var _widget = this.widget;
        
        //remove hover outline box display
        _widget.$container.off('.sleep');
    });
    
    return StaticStateSleep;
});