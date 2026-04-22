// Generated from grammar/Golampi.g4 by ANTLR 4.13.1
import org.antlr.v4.runtime.tree.ParseTreeListener;

/**
 * This interface defines a complete listener for a parse tree produced by
 * {@link GolampiParser}.
 */
public interface GolampiListener extends ParseTreeListener {
	/**
	 * Enter a parse tree produced by {@link GolampiParser#program}.
	 * @param ctx the parse tree
	 */
	void enterProgram(GolampiParser.ProgramContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#program}.
	 * @param ctx the parse tree
	 */
	void exitProgram(GolampiParser.ProgramContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#declaration}.
	 * @param ctx the parse tree
	 */
	void enterDeclaration(GolampiParser.DeclarationContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#declaration}.
	 * @param ctx the parse tree
	 */
	void exitDeclaration(GolampiParser.DeclarationContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#varDecl}.
	 * @param ctx the parse tree
	 */
	void enterVarDecl(GolampiParser.VarDeclContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#varDecl}.
	 * @param ctx the parse tree
	 */
	void exitVarDecl(GolampiParser.VarDeclContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#constDecl}.
	 * @param ctx the parse tree
	 */
	void enterConstDecl(GolampiParser.ConstDeclContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#constDecl}.
	 * @param ctx the parse tree
	 */
	void exitConstDecl(GolampiParser.ConstDeclContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#funcDecl}.
	 * @param ctx the parse tree
	 */
	void enterFuncDecl(GolampiParser.FuncDeclContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#funcDecl}.
	 * @param ctx the parse tree
	 */
	void exitFuncDecl(GolampiParser.FuncDeclContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#params}.
	 * @param ctx the parse tree
	 */
	void enterParams(GolampiParser.ParamsContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#params}.
	 * @param ctx the parse tree
	 */
	void exitParams(GolampiParser.ParamsContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#param}.
	 * @param ctx the parse tree
	 */
	void enterParam(GolampiParser.ParamContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#param}.
	 * @param ctx the parse tree
	 */
	void exitParam(GolampiParser.ParamContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#typeList}.
	 * @param ctx the parse tree
	 */
	void enterTypeList(GolampiParser.TypeListContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#typeList}.
	 * @param ctx the parse tree
	 */
	void exitTypeList(GolampiParser.TypeListContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#type}.
	 * @param ctx the parse tree
	 */
	void enterType(GolampiParser.TypeContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#type}.
	 * @param ctx the parse tree
	 */
	void exitType(GolampiParser.TypeContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#idList}.
	 * @param ctx the parse tree
	 */
	void enterIdList(GolampiParser.IdListContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#idList}.
	 * @param ctx the parse tree
	 */
	void exitIdList(GolampiParser.IdListContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#exprList}.
	 * @param ctx the parse tree
	 */
	void enterExprList(GolampiParser.ExprListContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#exprList}.
	 * @param ctx the parse tree
	 */
	void exitExprList(GolampiParser.ExprListContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#block}.
	 * @param ctx the parse tree
	 */
	void enterBlock(GolampiParser.BlockContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#block}.
	 * @param ctx the parse tree
	 */
	void exitBlock(GolampiParser.BlockContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#statement}.
	 * @param ctx the parse tree
	 */
	void enterStatement(GolampiParser.StatementContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#statement}.
	 * @param ctx the parse tree
	 */
	void exitStatement(GolampiParser.StatementContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#shortVarDecl}.
	 * @param ctx the parse tree
	 */
	void enterShortVarDecl(GolampiParser.ShortVarDeclContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#shortVarDecl}.
	 * @param ctx the parse tree
	 */
	void exitShortVarDecl(GolampiParser.ShortVarDeclContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#ifStmt}.
	 * @param ctx the parse tree
	 */
	void enterIfStmt(GolampiParser.IfStmtContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#ifStmt}.
	 * @param ctx the parse tree
	 */
	void exitIfStmt(GolampiParser.IfStmtContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#switchStmt}.
	 * @param ctx the parse tree
	 */
	void enterSwitchStmt(GolampiParser.SwitchStmtContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#switchStmt}.
	 * @param ctx the parse tree
	 */
	void exitSwitchStmt(GolampiParser.SwitchStmtContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#caseClause}.
	 * @param ctx the parse tree
	 */
	void enterCaseClause(GolampiParser.CaseClauseContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#caseClause}.
	 * @param ctx the parse tree
	 */
	void exitCaseClause(GolampiParser.CaseClauseContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#defaultClause}.
	 * @param ctx the parse tree
	 */
	void enterDefaultClause(GolampiParser.DefaultClauseContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#defaultClause}.
	 * @param ctx the parse tree
	 */
	void exitDefaultClause(GolampiParser.DefaultClauseContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#forStmt}.
	 * @param ctx the parse tree
	 */
	void enterForStmt(GolampiParser.ForStmtContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#forStmt}.
	 * @param ctx the parse tree
	 */
	void exitForStmt(GolampiParser.ForStmtContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#forClause}.
	 * @param ctx the parse tree
	 */
	void enterForClause(GolampiParser.ForClauseContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#forClause}.
	 * @param ctx the parse tree
	 */
	void exitForClause(GolampiParser.ForClauseContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#transferStmt}.
	 * @param ctx the parse tree
	 */
	void enterTransferStmt(GolampiParser.TransferStmtContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#transferStmt}.
	 * @param ctx the parse tree
	 */
	void exitTransferStmt(GolampiParser.TransferStmtContext ctx);
	/**
	 * Enter a parse tree produced by {@link GolampiParser#exprStmt}.
	 * @param ctx the parse tree
	 */
	void enterExprStmt(GolampiParser.ExprStmtContext ctx);
	/**
	 * Exit a parse tree produced by {@link GolampiParser#exprStmt}.
	 * @param ctx the parse tree
	 */
	void exitExprStmt(GolampiParser.ExprStmtContext ctx);
	/**
	 * Enter a parse tree produced by the {@code memberExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterMemberExpr(GolampiParser.MemberExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code memberExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitMemberExpr(GolampiParser.MemberExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code nilLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterNilLit(GolampiParser.NilLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code nilLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitNilLit(GolampiParser.NilLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code orExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterOrExpr(GolampiParser.OrExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code orExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitOrExpr(GolampiParser.OrExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code parenExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterParenExpr(GolampiParser.ParenExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code parenExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitParenExpr(GolampiParser.ParenExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code indexExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterIndexExpr(GolampiParser.IndexExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code indexExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitIndexExpr(GolampiParser.IndexExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code stringLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterStringLit(GolampiParser.StringLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code stringLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitStringLit(GolampiParser.StringLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code trueLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterTrueLit(GolampiParser.TrueLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code trueLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitTrueLit(GolampiParser.TrueLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code eqExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterEqExpr(GolampiParser.EqExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code eqExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitEqExpr(GolampiParser.EqExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code unaryExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterUnaryExpr(GolampiParser.UnaryExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code unaryExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitUnaryExpr(GolampiParser.UnaryExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code floatLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterFloatLit(GolampiParser.FloatLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code floatLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitFloatLit(GolampiParser.FloatLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code addExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterAddExpr(GolampiParser.AddExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code addExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitAddExpr(GolampiParser.AddExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code runeLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterRuneLit(GolampiParser.RuneLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code runeLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitRuneLit(GolampiParser.RuneLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code falseLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterFalseLit(GolampiParser.FalseLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code falseLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitFalseLit(GolampiParser.FalseLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code intLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterIntLit(GolampiParser.IntLitContext ctx);
	/**
	 * Exit a parse tree produced by the {@code intLit}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitIntLit(GolampiParser.IntLitContext ctx);
	/**
	 * Enter a parse tree produced by the {@code mulExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterMulExpr(GolampiParser.MulExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code mulExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitMulExpr(GolampiParser.MulExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code relExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterRelExpr(GolampiParser.RelExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code relExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitRelExpr(GolampiParser.RelExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code callExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterCallExpr(GolampiParser.CallExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code callExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitCallExpr(GolampiParser.CallExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code idExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterIdExpr(GolampiParser.IdExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code idExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitIdExpr(GolampiParser.IdExprContext ctx);
	/**
	 * Enter a parse tree produced by the {@code andExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void enterAndExpr(GolampiParser.AndExprContext ctx);
	/**
	 * Exit a parse tree produced by the {@code andExpr}
	 * labeled alternative in {@link GolampiParser#expr}.
	 * @param ctx the parse tree
	 */
	void exitAndExpr(GolampiParser.AndExprContext ctx);
}