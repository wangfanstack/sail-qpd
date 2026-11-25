package cn.sailstack.framework.websocket.core.sender.local;

import cn.sailstack.framework.websocket.core.sender.AbstractWebSocketMessageSender;
import cn.sailstack.framework.websocket.core.sender.WebSocketMessageSender;
import cn.sailstack.framework.websocket.core.session.WebSocketSessionManager;

/**
 * 本地的 {@link WebSocketMessageSender} 实现类
 * <p>
 * 注意：仅仅适合单机场景！！！
 *
 * @author 帆源码
 */
public class LocalWebSocketMessageSender extends AbstractWebSocketMessageSender {

    public LocalWebSocketMessageSender(WebSocketSessionManager sessionManager) {
        super(sessionManager);
    }

}
