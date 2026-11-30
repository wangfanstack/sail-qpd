package cn.sailstack.module.system.api.dict;

import cn.sailstack.framework.common.util.object.BeanUtils;
import cn.sailstack.framework.common.biz.system.dict.dto.DictDataRespDTO;
import cn.sailstack.module.system.dal.dataobject.dict.DictDataDO;
import cn.sailstack.module.system.service.dict.DictDataService;
import cn.sailstack.module.system.service.dict.DictTypeService;
import jakarta.annotation.Resource;
import org.springframework.stereotype.Service;

import java.util.Collection;
import java.util.List;

import static cn.sailstack.framework.common.exception.util.ServiceExceptionUtils.exception;
import static cn.sailstack.module.system.enums.ErrorCodeConstants.DICT_TYPE_NOT_EXISTS;

/**
 * 字典数据 API 实现类
 *
 * @author 芋道源码
 */
@Service
public class DictDataApiImpl implements DictDataApi {

    @Resource
    private DictDataService dictDataService;
    @Resource
    private DictTypeService dictTypeService;

    @Override
    public void validateDictDataList(String dictType, Collection<String> values) {
        dictDataService.validateDictDataList(dictType, values);
    }

    @Override
    public List<DictDataRespDTO> getDictDataList(String dictType) {
        List<DictDataDO> list = dictDataService.getDictDataListByDictType(dictType);
        return BeanUtils.toBean(list, DictDataRespDTO.class);
    }

    @Override
    public void validateDictTypeExists(String dictType) {
        if (dictTypeService.getDictType(dictType) == null) {
            throw exception(DICT_TYPE_NOT_EXISTS);
        }
    }

}
