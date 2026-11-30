
package cn.sailstack.framework.mybatis.core.util;

import cn.hutool.core.util.StrUtil;
import cn.sailstack.framework.common.util.object.ObjectUtils;
import cn.sailstack.framework.common.util.spring.SpringUtils;
import cn.sailstack.framework.mybatis.core.enums.DbTypeEnum;
import com.baomidou.mybatisplus.annotation.DbType;
import org.springframework.dao.DataAccessException;
import org.springframework.jdbc.datasource.ConnectionHolder;
import org.springframework.transaction.support.TransactionSynchronization;
import org.springframework.transaction.support.TransactionSynchronizationManager;
import org.springframework.util.ConcurrentReferenceHashMap;

import javax.sql.DataSource;
import java.sql.Connection;
import java.sql.DatabaseMetaData;
import java.sql.DriverManager;
import java.sql.SQLException;
import java.util.Locale;
import java.util.Map;

/**
 * JDBC 工具类（单数据源版本）
 *
 * @author 芋道源码
 */
public class JdbcUtils {

    /**
     * 数据源与 DB 类型的缓存；弱引用数据源，避免缓存阻止数据源回收
     */
    private static final Map<DataSource, DbType> DB_TYPE_CACHE =
            new ConcurrentReferenceHashMap<>(16,
                    ConcurrentReferenceHashMap.ReferenceType.WEAK);

    /**
     * 判断连接是否正确
     */
    public static boolean isConnectionOK(String url, String username, String password) {
        try (Connection ignored = DriverManager.getConnection(url, username, password)) {
            return true;
        } catch (Exception ex) {
            return false;
        }
    }

    /**
     * 获得 URL 对应的 DB 类型
     */
    public static DbType getDbType(String url) {
        DbType dbType = com.baomidou.mybatisplus.extension.toolkit.JdbcUtils.getDbType(url);
        return ObjectUtils.equalsAny(dbType, DbType.HIGH_GO, DbType.OPENGAUSS, DbType.GAUSS_DB)
                ? DbType.POSTGRE_SQL : dbType;
    }

    /**
     * 获取 Spring 容器中的唯一数据源
     */
    public static DataSource getDataSource() {
        return SpringUtils.getBean(DataSource.class);
    }

    /**
     * 获取当前事务绑定的数据库连接
     *
     * 不创建新连接，不关闭调用方持有的连接。
     */
    static Connection getTransactionalConnection() {
        Object resource = TransactionSynchronizationManager.getResource(getDataSource());
        return resource instanceof ConnectionHolder
                ? ((ConnectionHolder) resource).getConnection() : null;
    }

    /**
     * 获取当前数据库类型
     *
     * 事务内复用当前事务连接；
     * 非事务场景根据 DataSource 缓存数据库类型。
     */
    public static DbType getDbType() {
        Connection connection = getTransactionalConnection();
        if (connection != null) {
            try {
                return detectDbType(connection);
            } catch (SQLException e) {
                throw new IllegalArgumentException(e.getMessage(), e);
            }
        }
        return getDbType(getDataSource());
    }

    /**
     * 根据数据源实例缓存数据库类型
     */
    static DbType getDbType(DataSource dataSource) {
        return DB_TYPE_CACHE.computeIfAbsent(dataSource, JdbcUtils::detectDbType);
    }

    /**
     * 通过数据源获取连接并识别数据库类型
     */
    private static DbType detectDbType(DataSource dataSource) {
        try (Connection conn = dataSource.getConnection()) {
            return detectDbType(conn);
        } catch (SQLException e) {
            throw new IllegalArgumentException(e.getMessage(), e);
        }
    }

    /**
     * 通过数据库连接元数据识别数据库类型
     */
    private static DbType detectDbType(Connection connection) throws SQLException {
        DatabaseMetaData metaData = connection.getMetaData();
        String productName = metaData.getDatabaseProductName();

        DbType dbType = DbTypeEnum.find(productName);
        if (dbType != null || StrUtil.isBlank(productName)) {
            return dbType;
        }

        // 不使用 MyBatis Plus 的 URL 识别，避免在日志中打印完整 URL
        dbType = findDbTypeByNativeUrl(metaData.getURL());
        if (dbType == null) {
            throw new IllegalArgumentException("不支持的数据库产品：" + productName);
        }
        return dbType;
    }

    /**
     * 按原生 JDBC URL 识别数据库类型
     */
    private static DbType findDbTypeByNativeUrl(String url) {
        if (StrUtil.isBlank(url)) {
            return null;
        }

        String lowerUrl = url.toLowerCase(Locale.ROOT);
        if (lowerUrl.contains(":highgo:")) {
            return DbType.POSTGRE_SQL;
        }
        if (lowerUrl.contains(":mariadb:")) {
            return DbType.MARIADB;
        }
        return null;
    }

    /**
     * 判断 JDBC 连接是否为 SQLServer 数据库
     */
    public static boolean isSQLServer(String url) {
        return isSQLServer(getDbType(url));
    }

    /**
     * 判断数据库类型是否为 SQLServer
     */
    public static boolean isSQLServer(DbType dbType) {
        return ObjectUtils.equalsAny(dbType,
                DbType.SQL_SERVER, DbType.SQL_SERVER2005);
    }

    /**
     * 在当前事务提交后执行操作；无事务时立即执行
     */
    public static void executeAfterCommit(Runnable action) {
        if (!TransactionSynchronizationManager.isActualTransactionActive()
                || !TransactionSynchronizationManager.isSynchronizationActive()) {
            action.run();
            return;
        }

        TransactionSynchronizationManager.registerSynchronization(
                new TransactionSynchronization() {
                    @Override
                    public void afterCommit() {
                        action.run();
                    }
                });
    }

    /**
     * 存在实际事务时，重新抛出数据访问异常，交给事务回滚
     */
    public static void throwIfDataAccessExceptionInTransaction(Throwable ex) {
        if (ex instanceof DataAccessException
                && TransactionSynchronizationManager.isActualTransactionActive()) {
            throw (DataAccessException) ex;
        }
    }

}
