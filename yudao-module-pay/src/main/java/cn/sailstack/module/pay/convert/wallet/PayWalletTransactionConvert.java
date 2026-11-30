package cn.sailstack.module.pay.convert.wallet;

import cn.sailstack.framework.common.pojo.PageResult;
import cn.sailstack.module.pay.controller.admin.wallet.vo.transaction.PayWalletTransactionRespVO;
import cn.sailstack.module.pay.controller.app.wallet.vo.transaction.AppPayWalletTransactionRespVO;
import cn.sailstack.module.pay.dal.dataobject.wallet.PayWalletTransactionDO;
import cn.sailstack.module.pay.service.wallet.bo.WalletTransactionCreateReqBO;
import org.mapstruct.Mapper;
import org.mapstruct.factory.Mappers;

@Mapper
public interface PayWalletTransactionConvert {

    PayWalletTransactionConvert INSTANCE = Mappers.getMapper(PayWalletTransactionConvert.class);

    PageResult<PayWalletTransactionRespVO> convertPage2(PageResult<PayWalletTransactionDO> page);

    PayWalletTransactionDO convert(WalletTransactionCreateReqBO bean);

}
