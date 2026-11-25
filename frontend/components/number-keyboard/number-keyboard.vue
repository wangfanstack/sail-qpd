<template>
  <div class="pay-keyboard">
    <div class="pay-input">
      <div class="close-row">
        <image
          class="close-row-icon"
          src="/static/components/number-keyboard/cross.png"
          @click="payKeyboredClose"
        ></image>
        <div class="close-row-title">{{ $t('输入安全密码') }}</div>
        <image
                class="close-row-icon"
                src="/static/components/number-keyboard/cross.png"
                style=" opacity: 0"
        ></image>
      </div>
      <div class="pay-input-pad">
        <div class="pay-input-row">
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[0].value}}</span>
          </div>
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[1].value}}</span>
          </div>
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[2].value}}</span>
          </div>
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[3].value}}</span>
          </div>
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[4].value}}</span>
          </div>
          <div class="pay-child">
            <span class="pay-child-mask">{{payInputMask[5].value}}</span>
          </div>
        </div>
      </div>
     <!-- <div class="link">
        <div></div>
        <span @click="link">忘记密码?</span>
      </div>-->
    </div>
    <div class="keyboard">
      <div class="keyboard-row-flex">
        <div class="keyboard-row">
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('1')">
              <strong>1</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('2')">
              <strong>2</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('3')">
              <strong>3</strong>
            </div>
          </div>
        </div>
      </div>
      <div class="keyboard-row-flex">
        <div class="keyboard-row">
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('4')">
              <strong>4</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('5')">
              <strong>5</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('6')">
              <strong>6</strong>
            </div>
          </div>
        </div>
      </div>
      <div class="keyboard-row-flex">
        <div class="keyboard-row">
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('7')">
              <strong>7</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('8')">
              <strong>8</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('9')">
              <strong>9</strong>
            </div>
          </div>
        </div>
      </div>
      <div class="keyboard-row-flex">
        <div class="keyboard-row">
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child keyboard-row-child-none">
              <strong>10</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <div class="keyboard-row-child" @click="payKeyboardInput('0')">
              <strong>0</strong>
            </div>
          </div>
          <div class="keyboard-row-child-pad">
            <image
              class="keyboard-row-child-backspace"
              src="/static/components/number-keyboard/backspace.png"
              style="width:40px;height:40px"
              @click="payKeyboredBackspace"
            />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
	emits: [
		'on-cancel',
		'on-confirm',
		'on-model',
	],

  name: "number-keyboard",
  props: {
    value: [String, Number]
  },
  created() {
    this.currentValue =
      this.value === undefined || this.value === null ? "" : this.value;
  },
  data() {
    return {
      payInputValue: [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ],
      payInputMask: [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ],
      currentValue: "",
      maskCopy: [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ],
      isSubmit: false
    };
  },
  methods: {
    payKeyboardInput(value) {
      if (this.isSubmit == false) {
        let copy = this.payInputValue;
        let index;
        this.maskCopy = this.payInputValue;
        this.currentValue += value;
        for (var i = 0; i < copy.length; i++) {
          if (copy[i].value == "") {
            copy[i].value = value;
            this.maskCopy[i].value = "●";
            index = i;
            break;
          }
        }
        this.payInputValue = copy;
        this.payInputMask = this.maskCopy;
        this.$emit("on-model", this.currentValue);
        if (index == 5) {
          this.$emit("on-confirm");
          this.isSubmit = true;
        }
      }
    },
    payKeyboredBackspace() {
      let copy = this.payInputValue;
      let copyMask = this.payInputMask;
      let index;
      for (var i = copy.length - 1; i > -1; i--) {
        if (copy[i].value != "") {
          index = i;
          copy[i].value = "";
          copyMask[i].value = "";
          break;
        }
      }
      this.payInputValue = copy;
      this.payInputMask = copyMask;
      if (i > 0) {
        this.currentValue = this.currentValue.substring(0, i);
      } else if (i == 0) {
        this.currentValue = "";
      }
      this.$emit("on-model", this.currentValue);
    },
    payKeyboredClose() {
      this.$emit("on-cancel");
      this.currentValue = "";
      this.payInputValue = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
      this.payInputMask = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
      this.maskCopy = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
    },
    payKeyboredClear() {
      this.currentValue = "";
      this.payInputValue = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
      this.payInputMask = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
      this.maskCopy = [
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" },
        { value: "" }
      ];
      this.isSubmit = false;
    },
    link() {
      uni.navigateTo({
        url: "/pages/my/safetycenter/forfetsafepwd"
      });
    }
  }
};
</script>

<style lang="less" scoped>
</style>
