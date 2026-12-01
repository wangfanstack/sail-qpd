package cn.sailstack.module.bonus.enums;

import cn.sailstack.framework.common.exception.ErrorCode;

/**
 * Bonus 错误码枚举类
 * <p>
 * bonus 系统，使用 1-020-000-000 段
 *
 * @author sailstack
 */
public interface ErrorCodeConstants {

    // ========== 账务保护 1-020-000-000 ==========
    ErrorCode APPEND_ONLY_TABLE_FORBIDDEN = new ErrorCode(1_020_000_000, "奖金表({})只允许追加，禁止更新或删除");
    ErrorCode AMOUNT_SCALE_INVALID = new ErrorCode(1_020_000_001, "金额({})的小数位超过 2 位，不能转换为分");

    // ========== 配置：商品奖金规则 1-020-001-000 ==========
    ErrorCode PRODUCT_RULE_NOT_EXISTS = new ErrorCode(1_020_001_000, "商品奖金规则不存在");
    ErrorCode PRODUCT_RULE_SPU_NOT_EXISTS = new ErrorCode(1_020_001_001, "商品 SPU({}) 不存在");
    ErrorCode PRODUCT_RULE_SKU_NOT_EXISTS = new ErrorCode(1_020_001_002, "商品 SKU({}) 不存在");
    ErrorCode PRODUCT_RULE_SKU_NOT_IN_SPU = new ErrorCode(1_020_001_003, "商品 SKU({}) 不属于 SPU({})");

    // ========== 配置：PV 换算率 1-020-002-000 ==========
    ErrorCode EXCHANGE_RATE_NOT_EXISTS = new ErrorCode(1_020_002_000, "PV 换算率版本不存在");

    // ========== 配置：奖金规则版本 1-020-003-000 ==========
    ErrorCode RULE_VERSION_NOT_EXISTS = new ErrorCode(1_020_003_000, "奖金规则版本不存在");

    // ========== 身份 1-020_010_000、订单快照 1-020_011_000、奖金计算与账本 1-020_012_000、
    // 业务周与市场 1-020_013_000、结算 1-020_014_000、风控审批 1-020_015_000：后续阶段启用 ==========

}
