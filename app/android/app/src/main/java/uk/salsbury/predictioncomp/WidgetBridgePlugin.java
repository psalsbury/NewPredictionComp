package uk.salsbury.predictioncomp;

import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

/** Lets the website (assets/app/native.js) give the home screen widget the player's widget token, as on iPhone. */
@CapacitorPlugin(name = "WidgetBridge")
public class WidgetBridgePlugin extends Plugin {
    @PluginMethod
    public void setToken(PluginCall call) {
        String token = call.getString("token", "");
        if (!token.equals(PCWidget.token(getContext()))) {
            PCWidget.saveToken(getContext(), token);
            PCWidget.refreshAll(getContext());
        }
        call.resolve();
    }

    @PluginMethod
    public void refresh(PluginCall call) {
        PCWidget.refreshAll(getContext());
        call.resolve();
    }
}
