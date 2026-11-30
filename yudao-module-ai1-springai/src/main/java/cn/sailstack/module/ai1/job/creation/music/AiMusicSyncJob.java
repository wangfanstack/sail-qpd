package cn.sailstack.module.ai1.job.creation.music;

import cn.sailstack.framework.quartz.core.handler.JobHandler;
import cn.sailstack.framework.tenant.core.job.TenantJob;
import cn.sailstack.module.ai1.service.creation.music.AiMusicService;
import jakarta.annotation.Resource;
import lombok.extern.slf4j.Slf4j;
import org.springframework.stereotype.Component;

/**
 * AI 音乐同步 Job：查询中转生成进度、拆分歌曲、转存文件、处理超时
 *
 * @author 芋道源码
 */
@Component
@Slf4j
public class AiMusicSyncJob implements JobHandler {

    @Resource
    private AiMusicService musicService;

    @Override
    @TenantJob
    public String execute(String param) {
        int count = musicService.syncMusic();
        log.info("[execute][同步 AI 音乐 ({}) 个]", count);
        return String.format("同步 AI 音乐 %s 个", count);
    }

}
